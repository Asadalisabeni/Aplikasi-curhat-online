<?php

declare(strict_types=1);

namespace App\Modules\Notification\Domain;

/** Rendering and the privacy rule for template text (pure, no framework). */
final class TemplateText
{
    /**
     * Placeholders look like :name.
     *
     * @return list<string>
     */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:([a-z_]+)/', $text, $m);

        return array_values(array_unique($m[1]));
    }

    /** Push text appears on lock screens: it may not contain any placeholder (DL-007). */
    public static function allowedFor(Channel $channel, string $title, string $body): bool
    {
        return $channel !== Channel::Push || (! str_contains($title, ':') && ! str_contains($body, ':'));
    }

    /** @param  array<string, scalar>  $params */
    public static function render(string $text, array $params): string
    {
        // Longest keys first so :time does not eat :time_zone.
        uksort($params, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        foreach ($params as $k => $v) {
            $text = str_replace(':'.$k, (string) $v, $text);
        }

        return $text;
    }
}
