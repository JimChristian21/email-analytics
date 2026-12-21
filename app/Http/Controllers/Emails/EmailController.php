<?php

namespace App\Http\Controllers\Emails;

use App\Actions\Emails\DispatchEmail;
use App\Actions\Emails\SaveEmail;
use App\Enums\DeliveryMode;
use App\Enums\EmailIntent;
use App\Enums\EmailStatus;
use App\Enums\RecipientRole;
use App\Enums\RecipientStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Emails\EmailIndexRequest;
use App\Http\Requests\Emails\EmailRecipientIndexRequest;
use App\Http\Requests\Emails\EmailRequest;
use App\Http\Resources\EmailResource;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Email;
use App\Models\EmailRecipient;
use App\Models\EmailTemplate;
use App\Models\MailSetting;
use App\Services\AnalyticsService;
use App\Services\TemplateRenderer;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailController extends Controller
{
    public function index(EmailIndexRequest $request): Response
    {
        $filters = $request->filters();

        $performance = Email::query()
            ->withEngagementCounts()
            ->when($filters['search'], fn ($query, string $term) => $query->whereLike('subject', '%'.$term.'%'))
            ->when($filters['status'], fn ($query, string $status) => $query->where('status', $status));

        // From a subquery, so sorts can use the engagement count aliases.
        $emails = $request->sort()
            ->apply(Email::query()->fromSub($performance, 'emails'), fn ($query) => $query->latest('id'))
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('emails/Index', [
            'emails' => EmailResource::collection($emails),
            'filters' => $filters,
            'sort' => $request->sort()->toArray(),
            'statuses' => array_map(
                fn (EmailStatus $status) => ['value' => $status->value, 'label' => $status->label()],
                EmailStatus::cases(),
            ),
        ]);
    }

    public function create(Request $request): Response
    {
        $settings = MailSetting::current();
        $template = $request->integer('template') > 0 ? EmailTemplate::query()->find($request->integer('template')) : null;

        return $this->form(null, [
            'email_template_id' => $template?->id,
            'subject' => $template->subject ?? '',
            'from_name' => $template?->from_name,
            'from_email' => $template?->from_email,
            'html_body' => $template->html_body ?? '',
            'is_marketing' => true,
            'track_opens' => $settings->track_opens,
            'track_clicks' => $settings->track_clicks,
            'send_copy' => false,
            'scheduled_at' => null,
            'delivery_mode' => DeliveryMode::Individual->value,
            ...$this->emptyAudience(),
        ]);
    }

    public function store(EmailRequest $request, SaveEmail $save, DispatchEmail $dispatch): RedirectResponse
    {
        $email = $save->handle(null, $request->intent(), $request->toData());

        return $this->afterSave($email, $request->intent(), $dispatch);
    }

    public function show(EmailRecipientIndexRequest $request, Email $email, AnalyticsService $analytics): Response
    {
        $filters = $request->filters();

        $rows = $email->recipients()
            ->when($filters['search'], fn ($query, string $term) => $query->whereLike('email', '%'.$term.'%'))
            ->when($filters['status'], fn ($query, string $status) => $query->where('status', $status))
            // Files opened: attachment downloads plus views of linked documents.
            ->withCount(['events as files_count' => fn ($query) => $query->where(
                fn ($files) => $files->whereNotNull('email_attachment_id')
                    ->orWhereHas('link', fn ($link) => $link->whereNotNull('document_id')),
            )]);

        // From a subquery, so sorts can use the files_count alias.
        $recipients = $request->sort()
            ->apply(EmailRecipient::query()->fromSub($rows->getQuery(), 'email_recipients'), fn ($query) => $query->orderBy('id'))
            ->paginate(25)
            ->withQueryString()
            ->through(fn (EmailRecipient $recipient) => [
                'id' => $recipient->id,
                'email' => $recipient->email,
                'name' => $recipient->name,
                'status' => $recipient->status,
                'status_label' => $recipient->status->label(),
                'role' => $recipient->role->label(),
                'opens_count' => $recipient->opens_count,
                'clicks_count' => $recipient->clicks_count,
                // clicks_count includes files opened; split them for the table.
                'link_clicks_count' => max(0, $recipient->clicks_count - (int) $recipient->getAttribute('files_count')),
                'files_count' => (int) $recipient->getAttribute('files_count'),
                'sent_at' => $recipient->sent_at?->toIso8601String(),
                'error' => $recipient->error,
            ]);

        $email->load(['attachments', 'template:id,name']);

        return Inertia::render('emails/Show', [
            'email' => EmailResource::make($email)->resolve(),
            'templateName' => $email->template?->name,
            'sender' => $email->sender() !== null
                ? ['name' => $email->from_name, 'email' => (string) $email->from_email]
                : $this->defaultSender(),
            'audience' => $this->audienceSummary($email),
            'metrics' => $analytics->forEmail($email),
            'sharedEngagement' => $email->isShared() ? $analytics->sharedEngagement($email) : null,
            'statusCounts' => $email->recipients()
                ->toBase()
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'recipients' => $recipients,
            'attachmentDownloads' => $analytics->attachmentDownloads($email),
            'documentViews' => $analytics->documentViews($email),
            'filters' => $filters,
            'sort' => $request->sort()->toArray(),
            'recipientStatuses' => array_map(
                fn (RecipientStatus $status) => ['value' => $status->value, 'label' => $status->label()],
                RecipientStatus::cases(),
            ),
        ]);
    }

    public function edit(Email $email): Response|RedirectResponse
    {
        if (! $email->status->isEditable()) {
            return to_route('emails.show', $email);
        }

        $email->load(['contacts:id,email,first_name,last_name,unsubscribed_at,suppressed_at', 'groups:id', 'attachments']);

        return $this->form($email, [
            'email_template_id' => $email->email_template_id,
            'subject' => $email->subject,
            'from_name' => $email->from_name,
            'from_email' => $email->from_email,
            'html_body' => $email->html_body,
            'is_marketing' => $email->is_marketing,
            'track_opens' => $email->track_opens,
            'track_clicks' => $email->track_clicks,
            'send_copy' => $email->copy_to !== null,
            'scheduled_at' => $email->scheduled_at?->toIso8601String(),
            'delivery_mode' => $email->delivery_mode->value,
            ...$this->audienceValues($email),
        ]);
    }

    public function update(EmailRequest $request, Email $email, SaveEmail $save, DispatchEmail $dispatch): RedirectResponse
    {
        $email = $save->handle($email, $request->intent(), $request->toData());

        return $this->afterSave($email, $request->intent(), $dispatch);
    }

    public function destroy(Email $email): RedirectResponse
    {
        if ($email->status === EmailStatus::Sending) {
            $this->toast('This email is still sending and cannot be deleted yet.', 'error');

            return back();
        }

        $email->delete();

        $this->toast('Email deleted.');

        return to_route('emails.index');
    }

    private function afterSave(Email $email, EmailIntent $intent, DispatchEmail $dispatch): RedirectResponse
    {
        if ($intent === EmailIntent::Send) {
            $dispatch->handle($email);
            $this->toast('Email queued for sending.');

            return to_route('emails.show', $email);
        }

        if ($intent === EmailIntent::Schedule) {
            $this->toast('Email scheduled.');

            return to_route('emails.show', $email);
        }

        $this->toast('Draft saved.');

        return to_route('emails.edit', $email);
    }

    /**
     * Compose values for a new email: no recipients in any field.
     *
     * @return array<string, array<int, mixed>>
     */
    private function emptyAudience(): array
    {
        return [
            'contacts' => [], 'group_ids' => [],
            'cc_contacts' => [], 'cc_group_ids' => [],
            'bcc_contacts' => [], 'bcc_group_ids' => [],
        ];
    }

    /**
     * Compose values for the selected contacts and groups, split by header
     * role ("contacts"/"group_ids" are the To field).
     *
     * @return array<string, mixed>
     */
    private function audienceValues(Email $email): array
    {
        $values = [];

        foreach (RecipientRole::cases() as $role) {
            $prefix = $role === RecipientRole::To ? '' : $role->value.'_';

            $values[$prefix.'contacts'] = $email->contacts
                ->filter(fn (Contact $contact) => $this->pivotRole($contact) === $role)
                ->map(fn (Contact $contact) => [
                    'id' => $contact->id,
                    'email' => $contact->email,
                    'full_name' => $contact->full_name,
                    'can_receive' => $contact->canReceiveEmail(),
                ])->values();
            $values[$prefix.'group_ids'] = $email->groups
                ->filter(fn (ContactGroup $group) => $this->pivotRole($group) === $role)
                ->pluck('id')
                ->values();
        }

        return $values;
    }

    /**
     * Selected contacts and groups per header role, for the email page.
     *
     * @return array<string, array{contacts: int, groups: array<int, string>}>
     */
    private function audienceSummary(Email $email): array
    {
        $email->loadMissing(['contacts:id', 'groups:id,name']);
        $summary = [];

        foreach (RecipientRole::cases() as $role) {
            $groups = $email->groups->filter(fn (ContactGroup $group) => $this->pivotRole($group) === $role);
            $contacts = $email->contacts->filter(fn (Contact $contact) => $this->pivotRole($contact) === $role);

            if ($role === RecipientRole::To || $groups->isNotEmpty() || $contacts->isNotEmpty()) {
                $summary[$role->value] = [
                    'contacts' => $contacts->count(),
                    'groups' => $groups->pluck('name')->values()->all(),
                ];
            }
        }

        return $summary;
    }

    private function pivotRole(Contact|ContactGroup $model): RecipientRole
    {
        $pivot = $model->getRelationValue('pivot');
        $role = $pivot instanceof Pivot ? $pivot->getAttribute('role') : null;

        return RecipientRole::tryFrom(is_string($role) ? $role : '') ?? RecipientRole::To;
    }

    /**
     * The Mail settings sender, shown when an email has no sender of its own.
     *
     * @return array{name: string, email: string}
     */
    private function defaultSender(): array
    {
        $settings = MailSetting::current();

        return ['name' => $settings->from_name, 'email' => $settings->from_email];
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function form(?Email $email, array $values): Response
    {
        return Inertia::render('emails/Compose', [
            'email' => $email ? EmailResource::make($email)->resolve() : null,
            'values' => $values,
            'templates' => EmailTemplate::query()->orderBy('name')->get(['id', 'name', 'subject', 'from_name', 'from_email', 'html_body']),
            'defaultSender' => $this->defaultSender(),
            'groups' => ContactGroup::query()->withCount('contacts')->orderBy('name')->get(['id', 'name']),
            'variables' => TemplateRenderer::VARIABLES,
            'attachmentRules' => [
                'extensions' => EmailRequest::ATTACHMENT_EXTENSIONS,
                'maxFileKb' => EmailRequest::MAX_ATTACHMENT_KB,
                'maxTotalBytes' => EmailRequest::MAX_TOTAL_ATTACHMENT_BYTES,
            ],
        ]);
    }
}
