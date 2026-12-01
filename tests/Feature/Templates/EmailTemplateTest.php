<?php

use App\Mail\RecipientMessage;
use App\Models\EmailTemplate;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->user = signIn());

test('templates can be created, listed, updated and deleted', function () {
    $this->post(route('templates.store'), [
        'name' => 'Welcome',
        'subject' => 'Welcome {{first_name}}',
        'html_body' => '<p>Hello</p>',
    ])->assertRedirect();

    $template = EmailTemplate::sole();

    $this->get(route('templates.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('templates/Index')
            ->has('templates.data', 1)
            ->missing('templates.data.0.html_body'));

    $this->put(route('templates.update', $template), [
        'name' => 'Welcome v2',
        'subject' => 'Hi',
        'html_body' => '<p>Updated</p>',
    ])->assertRedirect(route('templates.edit', $template));

    expect($template->fresh()?->name)->toBe('Welcome v2');

    $this->delete(route('templates.destroy', $template));
    expect(EmailTemplate::count())->toBe(0);
});

test('subjects with line breaks are rejected', function () {
    $this->post(route('templates.store'), [
        'name' => 'Bad',
        'subject' => "Hi\r\nBcc: x@example.com",
        'html_body' => '<p>x</p>',
    ])->assertSessionHasErrors('subject');
});

test('a template can be duplicated', function () {
    $template = EmailTemplate::factory()->create(['name' => 'Original']);

    $this->post(route('templates.duplicate', $template))->assertRedirect();

    expect(EmailTemplate::count())->toBe(2)
        ->and(EmailTemplate::latest('id')->first()?->name)->toBe('Original (copy)');
});

test('the preview is rendered with sample data in a sandbox', function () {
    $template = EmailTemplate::factory()->create(['html_body' => '<p>Hi {{first_name}}</p><script>x</script>']);

    $response = $this->get(route('templates.preview', $template))->assertOk();

    expect($response->headers->get('Content-Security-Policy'))->toStartWith('sandbox');
    expect($response->getContent())->toContain('Hi Jane');
});

test('a test email is sent to the signed-in user with variables rendered', function () {
    Mail::fake();
    $template = EmailTemplate::factory()->create(['subject' => 'Hi {{first_name}}']);

    $this->post(route('templates.test', $template))->assertSessionHasNoErrors();

    Mail::assertSent(RecipientMessage::class, fn (RecipientMessage $mail) => $mail->hasTo($this->user->email)
        && $mail->subjectLine === '[Test] Hi Jane'
        && str_contains($mail->body, 'Hi Jane'));
});
