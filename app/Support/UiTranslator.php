<?php

namespace App\Support;

/**
 * Turns the English words on a rendered Finance / HR / Digital Marketing page into Kiswahili.
 * Only whole text pieces that appear in app/Support/Lang/ui_sw.php are replaced (plus placeholder,
 * title, aria-label and alt attributes); script, style, textarea, pre and code content is never touched,
 * so figures, names, data and links are never altered. Unknown text stays English.
 */
class UiTranslator
{
    /** @var array<string,string>|null */
    private static ?array $dictionary = null;

    public static function dictionary(): array
    {
        if (self::$dictionary === null) {
            self::$dictionary = [];
            foreach (glob(__DIR__.'/Lang/ui_sw*.php') ?: [] as $file) {
                self::$dictionary = array_merge(self::$dictionary, require $file);
            }
        }

        return self::$dictionary;
    }

    public static function translateHtml(string $html): string
    {
        $dict = self::dictionary();
        // Split out blocks that must stay exactly as they are.
        $parts = preg_split('~(<(script|style|textarea|pre|code)\b.*?</\2>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }

        $out = '';
        foreach ($parts as $i => $part) {
            $mod = $i % 3;                       // 0 = normal html, 1 = protected block, 2 = tag name inside the capture
            if ($mod === 1) {
                $out .= $part;
            } elseif ($mod === 0) {
                $out .= self::translateChunk($part, $dict);
            }
        }

        return $out;
    }

    /** Sentences with a changing number or name in them. */
    private static function byPattern(string $key): ?string
    {
        static $patterns = [
            '~^General company costs not counted: (.+)$~' => 'Gharama za kampuni zisizohesabiwa: $1',
            '~^Contributed (.+) · withdrawn (.+)$~u' => 'Iliyochangwa $1 · iliyochukuliwa $2',
            '~^(\d+) pending$~' => '$1 zinasubiri',
            '~^(\d+) overdue · (.+)$~u' => '$1 zimechelewa · $2',
            '~^Revenue (.+) · Costs (.+) · (.+) margin$~u' => 'Mapato $1 · Gharama $2 · faida $3',
            '~^Loans outstanding (.+)$~' => 'Mikopo inayodaiwa $1',
            '~^(\d+) (?:items?|entries) $~' => '$1',
        ];
        foreach ($patterns as $re => $to) {
            if (preg_match($re, $key)) {
                return preg_replace($re, $to, $key);
            }
        }

        return null;
    }

    private static function translateChunk(string $html, array $dict): string
    {
        // Text between tags.
        $html = preg_replace_callback('~>([^<>]+)<~', function ($m) use ($dict) {
            $text = $m[1];
            $key = trim((string) preg_replace('~\s+~u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
            if ($key === '') {
                return $m[0];
            }
            $to = $dict[$key] ?? self::byPattern($key);
            if ($to === null) {
                return $m[0];
            }
            preg_match('~^\s*~', $text, $lead);
            preg_match('~\s*$~', $text, $trail);

            return '>'.($lead[0] ?? '').e($to).($trail[0] ?? '').'<';
        }, $html) ?? $html;

        // A few visible attributes.
        return preg_replace_callback('~\b(placeholder|title|aria-label|alt)="([^"]*)"~', function ($m) use ($dict) {
            $key = trim(html_entity_decode($m[2]));

            return isset($dict[$key]) ? $m[1].'="'.e($dict[$key]).'"' : $m[0];
        }, $html) ?? $html;
    }
}
