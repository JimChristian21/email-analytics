<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Http\Requests\Templates\EmailTemplateIndexRequest;
use App\Http\Requests\Templates\EmailTemplateRequest;
use App\Http\Resources\EmailTemplateResource;
use App\Models\EmailTemplate;
use App\Services\TemplateRenderer;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class EmailTemplateController extends Controller
{
    public function index(EmailTemplateIndexRequest $request): Response
    {
        $search = $request->search();

        $templates = EmailTemplate::query()
            ->select(['id', 'name', 'subject', 'updated_at'])
            ->when($search, fn ($query, string $term) => $query->whereLike('name', '%'.$term.'%'))
            ->tap(fn ($query) => $request->sort()->apply($query, fn ($query) => $query->latest('updated_at')))
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('templates/Index', [
            'templates' => EmailTemplateResource::collection($templates),
            'filters' => ['search' => $search],
            'sort' => $request->sort()->toArray(),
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
