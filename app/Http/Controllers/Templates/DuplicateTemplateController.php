<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class DuplicateTemplateController extends Controller
{
    public function __invoke(EmailTemplate $template): RedirectResponse
    {
        $copy = $template->replicate();
        $copy->name = Str::limit($template->name, 140, '').' (copy)';
        $copy->save();

        $this->toast('Template duplicated.');

        return to_route('templates.edit', $copy);
    }
}
