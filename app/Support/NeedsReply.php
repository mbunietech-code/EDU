<?php

namespace App\Support;

/**
 * Tells a real question or request from a closing remark ("sawa", "asante", "ok", a thumbs up).
 * A customer's last message that only says thanks or goodbye is not waiting for anyone,
 * so it must not ring the team or trigger the "we are running late" auto reply.
 */
class NeedsReply
{
    /** Words that, on their own, close a conversation. A message made only of these needs no answer. */
    private const CLOSERS = [
        'sawa', 'sawasawa', 'sawaa', 'poa', 'poa sana', 'safi', 'vizuri', 'ok', 'okay', 'okey', 'oky', 'k', 'kk',
        'asante', 'ahsante', 'asanteni', 'sana', 'shukrani', 'nashukuru', 'nashukuru sana', 'thanks', 'thank', 'thanx', 'thx', 'tnx', 'ty', 'you',
        'nimeelewa', 'nimepata', 'nimeipata', 'nimeona', 'nimeisoma', 'nimemaliza', 'imeisha', 'imekuwa', 'tayari', 'imefanya', 'kazi',
        'hamna', 'hakuna', 'shida', 'wasiwasi', 'tatizo', 'good', 'great', 'nice', 'fine', 'done', 'noted', 'got', 'it', 'perfect', 'cool', 'alright',
        'baraka', 'mungu', 'akubariki', 'akubarikini', 'mbarikiwe', 'amina', 'amen', 'mashallah', 'inshallah',
        'kwaheri', 'kwa', 'heri', 'bye', 'goodbye', 'tutaonana', 'baadaye', 'usiku', 'mwema', 'siku', 'njema',
        'naam', 'sawa', 'basi', 'haya', 'karibu', 'pole', 'na', 'wewe', 'pia',
    ];

    public static function check(?string $body, string $type = 'text'): bool
    {
        if ($type !== 'text' && $type !== '') {
            return true; // a file, voice note or image is always something to look at
        }

        $text = mb_strtolower(trim((string) $body));
        if ($text === '') {
            return true; // nothing readable: do not guess, let a person look
        }
        if (str_contains($text, '?') || preg_match('/\d/u', $text)) {
            return true; // a question, or a number (amount, order, phone) that may need action
        }

        // Keep only letters and spaces; emoji and punctuation alone mean "no words".
        $words = preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\s]+/u', ' ', $text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return false; // only emoji or punctuation, for example a thumbs up
        }
        if (count($words) > 8) {
            return true;
        }

        foreach ($words as $w) {
            if (! in_array($w, self::CLOSERS, true)) {
                return true;
            }
        }

        return false;
    }
}
