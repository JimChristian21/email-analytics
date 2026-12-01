<?php

namespace App\Services;

/**
 * Replaces whitelisted {{variable}} placeholders. Templates are user-authored,
 * so they are never compiled as Blade/PHP — only plain string substitution.
 */
class TemplateRenderer
{
    /** @var list<string> */
    public const array VARIABLES = ['first_name', 'last_name', 'email', 'company'];

    private const string PATTERN = '/\{\{\s*([a-z_]+)\s*\}\}/i';

    /**
     * Render an HTML body. Values are HTML-escaped so contact data can never
     * inject markup into the email.
     *
     * @param  array<string, string>  $variables
     */
    public function renderHtml(string $html, array $variables): string
    {
        return $this->replace($html, $variables, fn (string $value): string => e($value));
    }

    /**
     * Render a subject line. Control characters (including CR/LF) are removed
     * to prevent email header injection.
     *
     * @param  array<string, string>  $variables
     */
    public function renderSubject(string $subject, array $variables): string
    {
        $rendered = $this->replace($subject, $variables, fn (string $value): string => $value);

        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $rendered));
    }

    /**
     * Example values used for previews and test sends.
     *
     * @return array<string, string>
     */
    public function sampleVariables(): array
    {
        return [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane.doe@example.com',
            'company' => 'Example Inc.',
        ];
    }

    /**
     * @param  array<string, string>  $variables
     * @param  callable(string): string  $escape
     */
    private function replace(string $template, array $variables, callable $escape): string
    {
        return (string) preg_replace_callback(self::PATTERN, function (array $match) use ($variables, $escape): string {
            $name = strtolower($match[1]);

            if (! in_array($name, self::VARIABLES, true)) {
                return $match[0];
            }

            return $escape($variables[$name] ?? '');
        }, $template);
    }
}
