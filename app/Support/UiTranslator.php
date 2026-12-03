<?php

namespace App\Support;

/**
 * Turns the English words on a rendered page into the language the user chose
 * (Kiswahili or Simplified Chinese).
 *
 * Only whole text pieces that appear in app/Support/Lang/ui_<locale>*.php are replaced
 * (plus placeholder, title, aria-label and alt attributes); script, style, textarea, pre
 * and code content is never touched, so figures, names, data and links are never altered.
 * Unknown text stays English.
 */
class UiTranslator
{
    /** @var array<string,array<string,string>> */
    private static array $dictionaries = [];

    /**
     * The dictionary for one language. English has none because the page is already English.
     *
     * @return array<string,string>
     */
    public static function dictionary(?string $locale = null): array
    {
        $locale = $locale ?: app()->getLocale();

        if (! array_key_exists($locale, self::$dictionaries)) {
            $dictionary = [];
            foreach (glob(__DIR__.'/Lang/ui_'.$locale.'*.php') ?: [] as $file) {
                $dictionary = array_merge($dictionary, require $file);
            }
            self::$dictionaries[$locale] = $dictionary;
        }

        return self::$dictionaries[$locale];
    }

    public static function translateHtml(string $html, ?string $locale = null): string
    {
        $locale = $locale ?: app()->getLocale();
        $dict = self::dictionary($locale);

        if ($dict === []) {
            return $html;
        }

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
                $out .= self::translateChunk($part, $dict, $locale);
            }
        }

        return $out;
    }

    /** Sentences with a changing number or name in them. */
    private static function byPattern(string $key, string $locale): ?string
    {
        $patterns = [
            'sw' => [
                '~^General company costs not counted: (.+)$~' => 'Gharama za kampuni zisizohesabiwa: $1',
                '~^Contributed (.+) · withdrawn (.+)$~u' => 'Iliyochangwa $1 · iliyochukuliwa $2',
                '~^(\d+) pending$~' => '$1 zinasubiri',
                '~^(\d+) overdue · (.+)$~u' => '$1 zimechelewa · $2',
                '~^Revenue (.+) · Costs (.+) · (.+) margin$~u' => 'Mapato $1 · Gharama $2 · faida $3',
                '~^Loans outstanding (.+)$~' => 'Mikopo inayodaiwa $1',
                '~^(\d+) (?:items?|entries) $~' => '$1',
                '~^Welcome back, (.+)$~u' => 'Karibu tena, $1',
                '~^Deadline: (.+)$~u' => 'Mwisho: $1',
                '~^(\d+) days?$~' => 'Siku $1',
                '~^(\d+) live now$~' => '$1 moja kwa moja sasa',
                '~^(\d+) classes? live right now$~' => 'Madarasa $1 moja kwa moja sasa',
                '~^(.+) · (\d+) (chapters?)$~u' => '$1 · $2 sura',
                '~^(\d+) assigned$~' => '$1 zimekabidhiwa',
                '~^Threshold: (\d+) days?$~' => 'Kiwango: siku $1',
            ],
            'zh' => [
                '~^Welcome back, (.+)$~u' => '欢迎回来，$1',
                '~^Deadline: (.+)$~u' => '截止日期：$1',
                '~^(\d+) days?$~' => '$1 天',
                '~^(\d+) live now$~' => '$1 个正在直播',
                '~^(\d+) classes? live right now$~' => '$1 节直播课程正在进行',
                '~^(.+) · (\d+) (chapters?)$~u' => '$1 · $2 章',
                '~^(\d+) assigned$~' => '已分配 $1 个',
                '~^Threshold: (\d+) days?$~' => '阈值：$1 天',
                '~^Live classes attended: (\d+)$~' => '已参加直播课程：$1 节',
                '~^No classes in (.+)$~u' => '暂无课程：$1',
            ],
        ][$locale] ?? [];

        foreach ($patterns as $re => $to) {
            if (preg_match($re, $key)) {
                return preg_replace($re, $to, $key);
            }
        }

        return null;
    }

    private static function translateChunk(string $html, array $dict, string $locale): string
    {
        // Text between tags.
        $html = preg_replace_callback('~>([^<>]+)<~', function ($m) use ($dict, $locale) {
            $text = $m[1];
            $key = trim((string) preg_replace('~\s+~u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
            if ($key === '') {
                return $m[0];
            }
            $to = $dict[$key] ?? self::byPattern($key, $locale);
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
