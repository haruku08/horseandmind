<?php
declare(strict_types=1);

/**
 * One layout for every email, in the Horse & Mind look (brand guide 15 Nov 2026, site.css tokens):
 * Snow page, light Old rose frame, white card with an Old rose top line, Licorice text,
 * serif headline (Fraunces isn't available in mail clients → Georgia), detail card in beige,
 * pill button in the readable accent #94554B, logo embedded (cid:logo – no external images, no tracking).
 * Table layout + inline styles, because that's what mail clients render reliably.
 *
 * Content: ['chip' => [text, tone], 'heading', 'intro' => [paragraphs], 'details' => [[label, value]],
 *           'after' => [paragraphs], 'links' => [[label, url], …] (row of outlined buttons, e.g. «In Kalender eintragen»),
 *           'later' => [paragraphs after the links], 'button' => [label, url], 'signature' => string,
 *           'preheader' => string (preview line in the inbox, hidden in the mail),
 *           'blocks' => [['h2', text] | ['p', text] | ['ul', [items]] | ['quote', text] | ['details', [[label, value]]]]]
 * Text in blocks may use **bold**; addresses, links and phone numbers become clickable.
 */
final class MailLayout
{
    public const INK = '#262318';
    public const GREY = '#686869';
    public const ROSE = '#C2847A';
    public const ACCENT = '#94554B';
    public const BEIGE = '#ECDFCE';
    public const TILE = '#F5EAE8';
    public const DETAIL_BG = '#FBF4F1';
    public const TONES = [
        'success' => ['#E7F4E2', '#40712C'],
        'warning' => ['#FFF0E1', '#915B26'],
        'info' => ['#DFF6FF', '#206E8D'],
        'rose' => ['#F6E8E5', '#7E4840'],
    ];
    private const SERIF = "Georgia,'Times New Roman',serif";
    private const SANS = "-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif";

    public static function text(array $c): string
    {
        $parts = [];
        foreach ($c['intro'] ?? [] as $p) {
            $parts[] = $p;
        }
        if (!empty($c['details'])) {
            $lines = [];
            foreach ($c['details'] as [$label, $value]) {
                if (trim((string) $value) === '') {
                    continue;
                }
                $lines[] = ($label !== '' ? $label . ': ' : '') . str_replace("\n", "\n  ", (string) $value);
            }
            $parts[] = implode("\n", $lines);
        }
        foreach ($c['after'] ?? [] as $p) {
            $parts[] = $p;
        }
        if (!empty($c['links'])) {
            $parts[] = implode("\n", array_map(fn ($l) => $l[0] . ': ' . $l[1], $c['links']));
        }
        foreach ($c['later'] ?? [] as $p) {
            $parts[] = $p;
        }
        foreach ($c['blocks'] ?? [] as [$type, $value]) {
            $parts[] = match ($type) {
                'h2' => mb_strtoupper(self::plain($value)),
                'ul' => implode("\n", array_map(fn ($i) => '• ' . self::plain($i), $value)),
                'details' => implode("\n", array_map(fn ($r) => ($r[0] !== '' ? self::plain($r[0]) . ': ' : '') . self::plain($r[1]), $value)),
                default => self::plain($value),
            };
        }
        if (!empty($c['button']) && !str_starts_with($c['button'][1], 'tel:')) {
            $parts[] = $c['button'][0] . ': ' . $c['button'][1];
        }
        if (!empty($c['signature'])) {
            $parts[] = $c['signature'];
        }
        return implode("\n\n", $parts);
    }

    public static function html(array $c, string $footer): string
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $p = fn (string $s, string $style = '') => '<p style="margin:0 0 16px;font:16px/1.6 ' . self::SANS . ';color:' . self::INK . ';' . $style . '">' . nl2br($e($s), false) . '</p>';

        $card = '';
        if (!empty($c['chip'])) {
            [$bg, $ink] = self::TONES[$c['chip'][1] ?? 'rose'] ?? self::TONES['rose'];
            $card .= '<p style="margin:0 0 12px"><span style="display:inline-block;padding:4px 12px;border-radius:999px;background:' . $bg . ';color:' . $ink
                . ';font:600 13px/1.4 ' . self::SANS . ';letter-spacing:.02em">' . $e($c['chip'][0]) . '</span></p>';
        }
        if (!empty($c['heading'])) {
            $card .= '<h1 style="margin:0 0 20px;font:400 28px/1.25 ' . self::SERIF . ';color:' . self::INK . '">' . $e($c['heading']) . '</h1>';
        }
        foreach ($c['intro'] ?? [] as $para) {
            $card .= $p($para);
        }
        $card .= self::detailCard($c['details'] ?? [], fn ($v) => self::linkify(nl2br($e((string) $v), false)));
        foreach ($c['after'] ?? [] as $para) {
            $card .= $p($para);
        }
        if (!empty($c['links'])) {
            // inline-blocks in one paragraph: side by side, wrapping on narrow phones
            $card .= '<p style="margin:0 0 16px">' . implode(' ', array_map(fn ($l) => '<a href="' . $e($l[1]) . '" style="display:inline-block;margin:0 6px 8px 0;padding:10px 18px;border:1.5px solid ' . self::ACCENT
                . ';border-radius:999px;font:600 15px/1.2 ' . self::SANS . ';color:' . self::ACCENT . ';text-decoration:none;white-space:nowrap">' . $e($l[0]) . '</a>', $c['links'])) . '</p>';
        }
        foreach ($c['later'] ?? [] as $para) {
            $card .= $p($para);
        }
        $rich = fn (string $s, string $style = '') => '<p style="margin:0 0 16px;font:16px/1.6 ' . self::SANS . ';color:' . self::INK . ';' . $style . '">' . self::inline($s) . '</p>';
        foreach ($c['blocks'] ?? [] as [$type, $value]) {
            $card .= match ($type) {
                'h2' => '<h2 style="margin:28px 0 12px;font:400 21px/1.3 ' . self::SERIF . ';color:' . self::INK . '">' . self::inline($value) . '</h2>',
                'ul' => '<ul style="margin:0 0 16px;padding:0 0 0 22px">' . implode('', array_map(fn ($i) => '<li style="margin:0 0 6px;font:16px/1.6 ' . self::SANS . ';color:' . self::INK . '">' . self::inline($i) . '</li>', $value)) . '</ul>',
                'quote' => '<p style="margin:0 0 20px;padding:2px 0 2px 16px;border-left:3px solid ' . self::ROSE . ';font:italic 18px/1.5 ' . self::SERIF . ';color:' . self::ACCENT . '">' . self::inline($value) . '</p>',
                'details' => self::detailCard($value, fn ($v) => self::inline((string) $v)),
                default => $rich($value),
            };
        }
        if (!empty($c['button'])) {
            $card .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:4px 0 ' . (empty($c['signature']) ? '0' : '24px') . '"><tr><td style="border-radius:999px;background:' . self::ACCENT . '">'
                . '<a href="' . $e($c['button'][1]) . '" style="display:inline-block;padding:12px 24px;border-radius:999px;font:600 16px/1.2 ' . self::SANS
                . ';color:#FFFFFF;text-decoration:none">' . $e($c['button'][0]) . '</a></td></tr></table>';
        }
        if (!empty($c['signature'])) {
            $card .= $p($c['signature'], 'margin-bottom:0');
        }

        return '<!doctype html><html lang="de-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . $e((string) ($c['heading'] ?? 'Horse & Mind')) . '</title></head>'
            . '<body style="margin:0;padding:0;background:' . self::TILE . '">'
            . (!empty($c['preheader']) ? '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">' . $e($c['preheader']) . str_repeat('&#8199;&#65279;&#847; ', 30) . '</div>' : '')
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . self::TILE . '"><tr><td align="center" style="padding:32px 16px">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px">'
            . '<tr><td align="center" style="padding:0 0 24px"><img src="cid:logo" width="120" alt="Horse &amp; Mind – by Manuela Pattynama" style="display:block;width:120px;height:auto;border:0"></td></tr>'
            . '<tr><td style="background:#FFFFFF;border:1px solid ' . self::BEIGE . ';border-top:4px solid ' . self::ROSE . ';border-radius:12px;padding:32px 28px">' . $card . '</td></tr>'
            . '<tr><td align="center" style="padding:24px 8px 0;font:13px/1.6 ' . self::SANS . ';color:' . self::GREY . '">' . self::linkify(nl2br($e($footer), false)) . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    /** Beige card with label/value rows; $value renders one (already escaped) value. */
    private static function detailCard(array $details, Closure $value): string
    {
        $rows = array_values(array_filter($details, fn ($r) => trim((string) $r[1]) !== ''));
        if (!$rows) {
            return '';
        }
        $e = fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;background:' . self::DETAIL_BG
            . ';border:1px solid ' . self::BEIGE . ';border-radius:12px;margin:4px 0 20px"><tr><td style="padding:6px 20px">';
        foreach ($rows as $i => [$label, $v]) {
            $border = $i ? 'border-top:1px solid ' . self::BEIGE . ';' : '';
            $html .= '<div style="padding:12px 0;' . $border . '">'
                . ($label !== '' ? '<div style="font:600 12px/1.4 ' . self::SANS . ';letter-spacing:.06em;text-transform:uppercase;color:' . self::GREY . ';margin-bottom:2px">' . $e($label) . '</div>' : '')
                . '<div style="font:600 16px/1.5 ' . self::SANS . ';color:' . self::INK . '">' . $value($v) . '</div></div>';
        }
        return $html . '</td></tr></table>';
    }

    /** Escaped text with **bold**, line breaks, and clickable addresses, links and phone numbers. */
    public static function inline(string $s): string
    {
        $html = htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // [Text](https://…) – kept aside so the other rules don't touch the link
        $links = [];
        $html = preg_replace_callback(self::LINK, function ($m) use (&$links) {
            $links[] = '<a href="' . $m[2] . '" style="color:' . self::ACCENT . ';text-decoration:underline">' . $m[1] . '</a>';
            return "\x01" . (count($links) - 1) . "\x02";
        }, $html) ?? $html;
        $html = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $html) ?? $html;
        $html = self::linkify($html);
        $html = preg_replace_callback(
            '/(?<![\w+])((?:\+41|0)\s?\d{2}(?:\s?\d{3})(?:\s?\d{2}){2})(?!\d)/',
            fn ($m) => '<a href="tel:+41' . substr(preg_replace('/\D/', '', str_starts_with($m[1], '+41') ? substr($m[1], 3) : substr($m[1], 1)), 0, 9) . '" style="color:' . self::ACCENT . ';text-decoration:none">' . $m[1] . '</a>',
            $html
        ) ?? $html;
        $html = preg_replace('/(?<![\w.\/])www\.horseandmind\.ch(\/[^\s<]*)?/', '<a href="https://horseandmind.ch$1" style="color:' . self::ACCENT . ';text-decoration:none">$0</a>', $html) ?? $html;
        $html = preg_replace_callback('/\x01(\d+)\x02/', fn ($m) => $links[(int) $m[1]] ?? '', $html) ?? $html;
        return nl2br($html, false);
    }

    /** Markdown-style link: [Text](https://…) */
    private const LINK = '/\[([^\]\n]+)\]\((https:\/\/[^\s()<>"]+)\)/u';

    /** Text version: no ** markers, links as «Text (URL)». */
    public static function plain(string $s): string
    {
        $s = preg_replace(self::LINK, '$1 ($2)', $s) ?? $s;
        return preg_replace('/\*\*(.+?)\*\*/u', '$1', $s) ?? $s;
    }

    /** Make e-mail addresses and our domain clickable (input is already escaped). */
    private static function linkify(string $html): string
    {
        $html = preg_replace('/(?<![\w.@\/])([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})/', '<a href="mailto:$1" style="color:' . self::ACCENT . ';text-decoration:none">$1</a>', $html) ?? $html;
        return preg_replace_callback(
            '#(?<![\w./@])(https://[^\s<]+|horseandmind\.ch(?:/[^\s<]*)?)#',
            fn ($m) => '<a href="' . (str_starts_with($m[0], 'https://') ? $m[0] : 'https://' . $m[0]) . '" style="color:' . self::ACCENT . ';text-decoration:none">' . $m[0] . '</a>',
            $html
        ) ?? $html;
    }
}
