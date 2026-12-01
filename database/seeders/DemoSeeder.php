<?php

namespace Database\Seeders;

use App\Enums\EmailEventType;
use App\Enums\RecipientStatus;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Email;
use App\Models\EmailEvent;
use App\Models\EmailRecipient;
use App\Models\EmailTemplate;
use Illuminate\Database\Seeder;

/**
 * Sample data for local development: `php artisan db:seed --class=DemoSeeder`.
 * Never run in production.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $customers = ContactGroup::factory()->create(['name' => 'Customers']);
        $newsletter = ContactGroup::factory()->create(['name' => 'Newsletter']);

        $contacts = Contact::factory()->count(40)->create();
        $customers->contacts()->attach($contacts->take(25)->pluck('id'));
        $newsletter->contacts()->attach($contacts->skip(10)->pluck('id'));
        Contact::factory()->unsubscribed()->count(3)->create();
        Contact::factory()->suppressed()->count(2)->create();

        EmailTemplate::factory()->create([
            'name' => 'Monthly newsletter',
            'subject' => 'News for {{first_name}}',
            'html_body' => '<h2>Hello {{first_name}}</h2><p>Here is what happened at {{company}} this month.</p>'
                .'<p><a href="https://example.com/blog">Read the blog</a></p>',
        ]);

        foreach (range(1, 4) as $i) {
            $email = Email::factory()->sent()->create([
                'subject' => "Product update #{$i}",
                'sent_at' => now()->subDays($i * 6),
            ]);

            foreach ($contacts->random(15) as $contact) {
                $sentAt = $email->sent_at;
                $opens = fake()->boolean(55) ? fake()->numberBetween(1, 4) : 0;
                $clicks = $opens > 0 && fake()->boolean(35) ? fake()->numberBetween(1, 2) : 0;
                $bounced = fake()->boolean(5);

                $recipient = EmailRecipient::factory()->for($email, 'message')->for($contact)->create([
                    'email' => $contact->email,
                    'name' => $contact->full_name,
                    'status' => $bounced ? RecipientStatus::Bounced : RecipientStatus::Delivered,
                    'rendered_subject' => $email->subject,
                    'rendered_html' => '<p>Hi '.e((string) $contact->first_name).', this is a sample email.</p>',
                    'sent_at' => $sentAt,
                    'delivered_at' => $bounced ? null : $sentAt,
                    'bounced_at' => $bounced ? $sentAt : null,
                    'opens_count' => $bounced ? 0 : $opens,
                    'clicks_count' => $bounced ? 0 : $clicks,
                    'first_opened_at' => ! $bounced && $opens ? $sentAt?->addHours(2) : null,
                    'first_clicked_at' => ! $bounced && $clicks ? $sentAt?->addHours(3) : null,
                ]);

                $this->events($recipient, EmailEventType::Sent, 1, 0);
                $this->events($recipient, $bounced ? EmailEventType::Bounced : EmailEventType::Delivered, 1, 0);
                $this->events($recipient, EmailEventType::Opened, $recipient->opens_count, 2);
                $this->events($recipient, EmailEventType::Clicked, $recipient->clicks_count, 3);
            }
        }

        Email::factory()->create(['subject' => 'Draft: holiday hours']);
        Email::factory()->scheduled(now()->addDays(2))->create(['subject' => 'Scheduled: webinar reminder']);
    }

    private function events(EmailRecipient $recipient, EmailEventType $type, int $count, int $hoursAfter): void
    {
        for ($i = 0; $i < $count; $i++) {
            EmailEvent::query()->create([
                'email_recipient_id' => $recipient->id,
                'type' => $type,
                'occurred_at' => $recipient->sent_at?->addHours($hoursAfter + $i * 5),
            ]);
        }
    }
}
