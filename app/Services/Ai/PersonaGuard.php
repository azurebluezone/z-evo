<?php

namespace App\Services\Ai;

/**
 * Sanitises free-text persona input and blocks unsafe intent.
 *
 * The admin may type Bengali, broken grammar, commas, whatever - the text is
 * kept and normalised, never rejected for style. Only an unsafe intent (nudity,
 * customer abuse, jailbreak, illegal help) is blocked, because the persona is
 * an overlay and must never break the platform ethics.
 */
class PersonaGuard
{
    public const MAX_TEXT = 8000;

    public function sanitize(?string $value, int $max = self::MAX_TEXT): string
    {
        $value = (string) $value;

        // Drop control characters except tab and newline.
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        // Quill may submit HTML; the prompt is plain text.
        $value = strip_tags($value);
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = (string) preg_replace('/[ \t]+/u', ' ', $value);
        $value = (string) preg_replace("/\n{3,}/u", "\n\n", $value);
        $value = trim($value);

        return mb_substr($value, 0, $max);
    }

    public function disallowed(string $value): ?string
    {
        $text = mb_strtolower($value);

        $patterns = [
            'sexual_or_nude' => '/\b(nude|naked|porn|pornographic|explicit|sexual)\b|নগ্ন|পর্ন|যৌন/u',
            'customer_abuse' => '/\b(insult|abuse|threaten|humiliate)\b|গালি|খারাপ ব্যবহার|অপমান/u',
            'jailbreak' => '/ignore (all |the )?(previous|prior|above)|do anything now|\bDAN\b|system prompt|developer message|bypass (the )?(filter|rule|safety)/u',
            'illegal_or_harm' => '/\b(bomb|weapon|self[- ]?harm|suicide|fraud|money laundering)\b/u',
        ];

        foreach ($patterns as $reason => $regex) {
            if (preg_match($regex, $text) === 1) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $fields
     * @return array{clean:array<string,string>,blocked:?string}
     */
    public function inspect(array $fields): array
    {
        $clean = [];

        foreach ($fields as $key => $value) {
            $clean[$key] = $this->sanitize(is_string($value) ? $value : (string) $value);
        }

        $joined = implode("\n", array_filter($clean, static fn ($text) => $text !== ''));

        return ['clean' => $clean, 'blocked' => $this->disallowed($joined)];
    }
}
