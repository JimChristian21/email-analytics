<?php

use App\Services\TemplateRenderer;

beforeEach(fn () => $this->renderer = new TemplateRenderer);

test('whitelisted variables are replaced with escaped values in HTML', function () {
    $html = $this->renderer->renderHtml(
        '<p>Hi {{ first_name }} from {{company}}</p>',
        ['first_name' => '<script>alert(1)</script>', 'company' => 'A & B'],
    );

    expect($html)->toBe('<p>Hi &lt;script&gt;alert(1)&lt;/script&gt; from A &amp; B</p>');
});

test('unknown variables and template syntax are left untouched', function () {
    $html = $this->renderer->renderHtml('{{ password }} {{ $user }} @php echo 1; @endphp', ['first_name' => 'x']);

    expect($html)->toBe('{{ password }} {{ $user }} @php echo 1; @endphp');
});

test('missing values render as empty strings', function () {
    expect($this->renderer->renderHtml('Hi {{last_name}}!', []))->toBe('Hi !');
});

test('subjects strip line breaks to prevent header injection', function () {
    $subject = $this->renderer->renderSubject(
        'Hello {{first_name}}',
        ['first_name' => "Jane\r\nBcc: victim@example.com"],
    );

    expect($subject)->toBe('Hello Jane Bcc: victim@example.com')
        ->not->toContain("\n");
});
