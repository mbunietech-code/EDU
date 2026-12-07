<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/**
 * Grammar and spelling through a LanguageTool server that we run ourselves.
 * The text goes only to config('wordcraft.languagetool_url'); when that is empty the feature is off.
 */
class LanguageToolClient
{
    /** LanguageTool and the browser both count UTF-16 code units, not code points. */
    private static function units(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    public function enabled(): bool
    {
        return (string) config('wordcraft.languagetool_url') !== '';
    }

    /**
     * @param  array<int, array{index:int, text:string}>  $blocks  paragraphs of the document
     * @return array<int, array<string, mixed>>  issues pointing back to a paragraph and a position inside it
     */
    public function check(array $blocks, string $language): array
    {
        // One request for the whole text: paragraphs are joined by a newline, and every match is mapped back.
        $starts = [];
        $joined = '';
        foreach ($blocks as $b) {
            $starts[] = ['start' => self::units($joined), 'len' => self::units($b['text']), 'index' => $b['index']];
            $joined .= $b['text']."\n";
        }
        if (trim($joined) === '') {
            return [];
        }

        $response = Http::asForm()->timeout((int) config('wordcraft.languagetool_timeout', 25))
            ->post(rtrim((string) config('wordcraft.languagetool_url'), '/').'/v2/check', [
                'text' => $joined,
                'language' => $language,
                'enabledOnly' => 'false',
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('The grammar server answered with HTTP '.$response->status().'.');
        }

        $issues = [];
        foreach ((array) $response->json('matches', []) as $m) {
            $offset = (int) ($m['offset'] ?? 0);
            $length = (int) ($m['length'] ?? 0);
            foreach ($starts as $block) {
                if ($offset >= $block['start'] && $offset + $length <= $block['start'] + $block['len']) {
                    $issues[] = [
                        'block' => $block['index'],
                        'offset' => $offset - $block['start'],
                        'length' => $length,
                        'message' => (string) ($m['message'] ?? ''),
                        'short' => (string) ($m['shortMessage'] ?? ''),
                        'category' => (string) ($m['rule']['category']['name'] ?? ''),
                        'rule' => (string) ($m['rule']['id'] ?? ''),
                        'replacements' => collect($m['replacements'] ?? [])->pluck('value')->filter(fn ($v) => is_string($v) && $v !== '')->take(5)->values()->all(),
                    ];
                    break;
                }
            }
        }

        return $issues;
    }
}
