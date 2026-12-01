<?php

namespace App\Http\Controllers\Templates;

use App\Http\Controllers\Controller;
use App\Http\Responses\SandboxedHtmlResponse;
use App\Models\EmailTemplate;
use App\Services\TemplateRenderer;

/**
 * Renders a saved template with sample variables, for the sandboxed preview iframe.
 */
class TemplatePreviewController extends Controller
{
    public function __invoke(EmailTemplate $template, TemplateRenderer $renderer): SandboxedHtmlResponse
    {
        return new SandboxedHtmlResponse(
            $renderer->renderHtml($template->html_body, $renderer->sampleVariables()),
        );
    }
}
