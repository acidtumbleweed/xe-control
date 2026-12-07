<?php

namespace XeControl;

/**
 * phpxe-desktop's newest release on GitHub (the public API; no sign-in), remembered for `FRESH` seconds in the cache
 * folder so opening the panel doesn't ask every time. Only what's shown is kept: the tag, when, the notes, the page.
 */
final class Releases
{
    public const REPO = 'acidtumbleweed/phpxe-desktop';
    public const FRESH = 6 * 3600;
    private const MAX_NOTES = 6000;

    public function __construct(private string $cacheDir)
    {
    }

    /** ['version', 'tag', 'date', 'notes', 'url', 'checked'] or ['error', 'checked']. */
    public function Latest(bool $fresh = false): array
    {
        $file = $this->cacheDir . '/latest-phpxe-desktop.json';
        $kept = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        if (!$fresh && is_array($kept) && time() - (int)($kept['checked'] ?? 0) < self::FRESH && empty($kept['error']))
            return $kept;
        $body = Http::Get('https://api.github.com/repos/' . self::REPO . '/releases/latest', 1_000_000);
        $data = $body !== null ? json_decode($body, true) : null;
        if (!is_array($data) || !is_string($data['tag_name'] ?? null))
        {
            $out = ['error' => 'GitHub didn\'t answer (no network, or too many questions from here this hour).', 'checked' => time()];
            // What was known before still stands.
            return is_array($kept) && empty($kept['error']) ? $kept + ['stale' => true] : $out;
        }
        $out = self::Read($data) + ['checked' => time()];
        @file_put_contents($file, json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $out;
    }

    /** The parts of GitHub's answer that are shown (other people's text: the page shows it with textContent). */
    public static function Read(array $data): array
    {
        $tag = (string)$data['tag_name'];
        $url = (string)($data['html_url'] ?? '');
        return [
            'tag' => mb_substr($tag, 0, 40),
            'version' => ltrim(mb_substr($tag, 0, 40), 'v'),
            'date' => substr((string)($data['published_at'] ?? ''), 0, 10),
            'notes' => mb_substr(trim((string)($data['body'] ?? '')), 0, self::MAX_NOTES),
            'url' => str_starts_with($url, 'https://github.com/' . self::REPO . '/') ? $url : 'https://github.com/' . self::REPO . '/releases',
        ];
    }

    /** -1, 0, 1 like version_compare, for x.y.z (a pre-release counts before its release). */
    public static function Compare(string $a, string $b): int
    {
        return version_compare(ltrim($a, 'v'), ltrim($b, 'v'));
    }
}
