<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class IdolProfileTranslation
{
    public const FIELDS = ['description', 'agency', 'position', 'genre', 'leader'];
    private const STORE = 'idol-profile-translations';
    private const COOLDOWN = 'google-translation-cooldown';

    public static function fields(string $type): array
    {
        return $type === 'individual' ? ['description', 'agency', 'position'] : ['description', 'agency', 'genre', 'leader'];
    }

    public function prepare(string $text, string $source, string $target, array $names, ?string $officialName = null): array
    {
        $names = array_values(array_unique(array_filter(array_map('trim', $names))));
        usort($names, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $tokens = [];
        $prefix = 'ZXQ'.substr(hash('sha256', $text), 0, 8).'Q';
        $alternatives = array_map(fn (string $name) => preg_quote($name, '/'), $names);
        $payload = $alternatives === [] ? $text : preg_replace_callback(
            '/(?<![\p{Latin}\d])(?:'.implode('|', $alternatives).')(?![\p{Latin}\d])/u',
            function (array $match) use (&$tokens, $prefix, $officialName): string {
                $token = $prefix.count($tokens).'QXZ';
                $tokens[$token] = $officialName ?: $match[0];

                return $token;
            },
            $text,
        );
        $key = 'idol-profile-translation:'.hash('sha256', json_encode([$source, $target, $payload], JSON_THROW_ON_ERROR));

        return compact('text', 'payload', 'tokens', 'source', 'target', 'key') + [
            'identity' => $tokens !== [] && trim(strtr($payload, array_fill_keys(array_keys($tokens), ''))) === '',
        ];
    }

    public function billableCharacters(array $job, bool $retryFailed): int
    {
        $cache = Cache::store(self::STORE);

        return $job['identity'] || $cache->has($job['key'])
            || (!$retryFailed && $cache->has($job['key'].':failed'))
            ? 0 : mb_strlen($job['payload']);
    }

    /**
     * Cache successful provider responses before saving profile rows so interrupted writes
     * can be retried without another API request. Failed or ambiguous calls require opt-in.
     */
    public function generate(array $job, bool $retryFailed): ?string
    {
        if ($job['identity']) {
            return strtr($job['payload'], $job['tokens']);
        }

        $cache = Cache::store(self::STORE);
        $result = $cache->lock($job['key'].':lock', 60)->block(3, function () use ($cache, $job, $retryFailed) {
            $cached = $cache->get($job['key']);
            if (is_string($cached)) {
                return $cached;
            }
            $failureKey = $job['key'].':failed';
            if ($cache->has(self::COOLDOWN) || (!$retryFailed && $cache->has($failureKey))) {
                return null;
            }
            $key = config('services.google_translate.api_key');
            if (!is_string($key) || trim($key) === '') {
                throw new RuntimeException('Google Cloud Translation is not configured.');
            }
            // Record the attempt before calling Google, including an interruption before a response.
            if (!$cache->forever($failureKey, true)) {
                throw new RuntimeException('Translation attempt could not be recorded.');
            }
            try {
                for ($attempt = 0; $attempt < 3; $attempt++) {
                    $response = Http::asJson()->withQueryParameters(['key' => $key])->connectTimeout(3)->timeout(8)
                        ->post('https://translation.googleapis.com/language/translate/v2', array_filter([
                            'q' => $job['payload'], 'source' => $job['source'], 'target' => $job['target'], 'format' => 'text',
                        ], fn ($value) => $value !== ''));
                    $retryAfter = $response->header('Retry-After');
                    $timestamp = $retryAfter && !ctype_digit($retryAfter) ? strtotime($retryAfter) : false;
                    $delay = $timestamp !== false ? max(1, $timestamp - time()) : (int) ($retryAfter ?: 2 ** $attempt);
                    if ($response->status() !== 429 || $attempt === 2 || $delay > 5) {
                        break;
                    }
                    sleep(max(1, $delay));
                }
            } catch (ConnectionException) {
                return null;
            }
            if ($response->status() === 429) {
                $cache->put(self::COOLDOWN, true, max(5, $delay));
                $cache->forget($failureKey);

                return null;
            }
            $translated = $response->successful() ? $response->json('data.translations.0.translatedText') : null;
            if (!is_string($translated) || trim($translated) === '') {
                return null;
            }
            $translated = trim(html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            foreach (array_keys($job['tokens']) as $token) {
                if (substr_count($translated, $token) !== 1) {
                    return null;
                }
            }
            if (!$cache->forever($job['key'], $translated)) {
                throw new RuntimeException('Translation response could not be recorded.');
            }
            $cache->forget($failureKey);

            return $translated;
        });

        return is_string($result) ? strtr($result, $job['tokens']) : null;
    }
}
