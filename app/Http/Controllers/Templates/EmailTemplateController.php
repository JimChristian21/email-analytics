<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Http\Requests\Templates\EmailTemplateRequest;
use App\Http\Resources\EmailTemplateResource;
use App\Models\EmailTemplate;
use App\Services\TemplateRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        $templates = EmailTemplate::query()
            ->select(['id', 'name', 'subject', 'updated_at'])
            ->when($search, fn ($query, string $term) => $query->whereLike('name', '%'.$term.'%'))
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('templates/Index', [
            'templates' => EmailTemplateResource::collection($templates),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('templates/Form', [
            'template' => null,
            'variables' => TemplateRenderer::VARIABLES,
        ]);
    }

    public function store(EmailTemplateRequest $request): RedirectResponse
    {
        $template = EmailTemplate::create($request->validated());

        $this->toast('Template created.');

        return to_route('templates.edit', $template);
    }

    public function edit(EmailTemplate $template): Response
    {
        return Inertia::render('templates/Form', [
            'template' => EmailTemplateResource::make($template)->resolve(),
            'variables' => TemplateRenderer::VARIABLES,
        ]);
    }

    public function update(EmailTemplateRequest $request, EmailTemplate $template): RedirectResponse
    {
        $template->update($request->validated());

        $this->toast('Template saved.');

        return to_route('templates.edit', $template);
    }

    public function destroy(EmailTemplate $template): RedirectResponse
    {
        $template->delete();

        $this->toast('Template deleted.');

        return to_route('templates.index');
    }
}
