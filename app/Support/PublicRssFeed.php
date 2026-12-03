<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublicRssFeed
{
    private const LIMIT = 50;
    private const CACHE_KEY = 'public-rss.xml';
    private const GENERATION_KEY = 'public-rss.generation';

    public function __construct(
        private readonly PublicFanPostList $fanPosts,
        private readonly IdolLocalizationResolver $localizations,
    ) {}

    public function xml(): string
    {
        $cacheKey = self::CACHE_KEY.'.quizzes-'.(int) (bool) config('features.quizzes');
        // A feed being built when moderation commits must not refill the cache with that older snapshot.
        do {
            $generation = Cache::get(self::GENERATION_KEY);
            $cached = Cache::get($cacheKey);
            if ($cached !== null && $cached['generation'] === $generation) {
                return $cached['xml'];
            }

            $xml = $this->generate();
        } while ($generation !== Cache::get(self::GENERATION_KEY));

        Cache::put($cacheKey, ['generation' => $generation, 'xml' => $xml], now()->addMinutes(30));

        return $xml;
    }

    public static function invalidate(): void
    {
        Cache::forever(self::GENERATION_KEY, (string) Str::uuid());
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::CACHE_KEY.'.quizzes-0');
        Cache::forget(self::CACHE_KEY.'.quizzes-1');
    }

    private function generate(): string
    {
        $now = CarbonImmutable::now('UTC');
        $base = rtrim((string) config('app.url'), '/');
        $entries = collect([
            ...$this->postEntries($now),
            ...$this->profileEntries($now),
            ...(config('features.quizzes') ? $this->quizEntries($now) : []),
        ])->sortBy([['publishedAt', 'desc'], ['idx', 'desc'], ['guid', 'asc']])->take(self::LIMIT);

        $document = new DOMDocument('1.0', 'UTF-8');
        $rss = $document->appendChild($document->createElement('rss'));
        $rss->setAttribute('version', '2.0');
        $channel = $rss->appendChild($document->createElement('channel'));
        $this->text($channel, 'title', 'IdolRanking');
        $this->text($channel, 'link', $base.'/');
        $this->text($channel, 'description', config('features.quizzes')
            ? 'Latest Fan Posts, idol and group profiles, and quizzes from IdolRanking.'
            : 'Latest Fan Posts and idol and group profiles from IdolRanking.');
        $atomLink = $channel->appendChild($document->createElementNS('http://www.w3.org/2005/Atom', 'atom:link'));
        $atomLink->setAttribute('rel', 'self');
        $atomLink->setAttribute('type', 'application/rss+xml');
        $atomLink->setAttribute('href', $base.route('rss', absolute: false));

        foreach ($entries as $entry) {
            $item = $channel->appendChild($document->createElement('item'));
            if (isset($entry['language'])) {
                $item->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:lang', $entry['language']);
            }
            $this->text($item, 'title', $entry['title']);
            $this->text($item, 'link', $base.parse_url($entry['url'], PHP_URL_PATH));
            $this->text($item, 'description', $this->description($entry['description'], $entry['title']));
            $this->text($item, 'pubDate', $entry['publishedAt']->toRssString());
            $this->text($item, 'guid', $entry['guid'])->setAttribute('isPermaLink', 'false');
        }

        return $document->saveXML();
    }

    private function postEntries(CarbonImmutable $now): array
    {
        return $this->fanPosts->publishedQuery()
            ->where('p.fan_post_code', '<>', '')
            ->select('p.idx', 'p.fan_post_code', 'p.title', 'p.content', 'p.language_code')
            ->selectRaw('COALESCE(p.published_at, p.created_at) AS publication_date')
            ->whereRaw('COALESCE(p.published_at, p.created_at) <= ?', [$now->format('Y-m-d H:i:s.u')])
            ->orderByDesc('publication_date')->orderByDesc('p.idx')->limit(self::LIMIT)->get()
            ->map(fn (object $post): array => [
                'idx' => (int) $post->idx,
                'title' => $post->title,
                'description' => $post->content,
                'url' => PublicUrl::fanPost($post),
                'publishedAt' => CarbonImmutable::parse($post->publication_date, 'UTC'),
                'guid' => 'urn:idolranking:fan-post:'.$post->fan_post_code,
                'language' => FanPostLanguages::canonicalCode($post->language_code),
            ])->all();
    }

    private function profileEntries(CarbonImmutable $now): array
    {
        $idols = DB::table('idols')->where('status', 'active')->where('slug', '<>', '')
            ->where('created_at', '<=', $now->format('Y-m-d H:i:s.u'))
            ->orderByDesc('created_at')->orderByDesc('idx')->limit(self::LIMIT)
            ->get(['idx', 'slug', 'type', 'name', 'english_name', 'content', 'created_at']);
        $localized = config('locales.prefixed_public_urls') && $idols->isNotEmpty()
            ? $this->localizations->profiles($idols->pluck('idx')->all(), [PublicNavigation::DEFAULT_LOCALE, 'en'])
            : null;

        return $idols->map(function (object $idol) use ($localized): array {
            $locale = PublicNavigation::DEFAULT_LOCALE;
            $profiles = $localized?->get($idol->idx);
            if ($localized !== null && !in_array($locale, $this->localizations->indexableLocales($idol, $profiles), true)) {
                $locale = 'en';
            }
            $route = $idol->type === 'group' ? 'group.show' : 'idol.show';

            return [
                'idx' => (int) $idol->idx,
                'title' => trim($idol->name) !== '' ? $idol->name : ($idol->english_name ?? $idol->slug),
                'description' => filled($idol->content) ? $idol->content : $profiles?->get($locale)?->description,
                'url' => PublicNavigation::url($route, ['slug' => $idol->slug], $locale),
                'publishedAt' => CarbonImmutable::parse($idol->created_at, 'UTC'),
                'guid' => 'urn:idolranking:profile:'.$idol->slug,
            ];
        })->all();
    }

    private function quizEntries(CarbonImmutable $now): array
    {
        return PublicQuizList::query()
            ->where('creator.member_level', '>', 0)->where('creator.status', 'active')->whereNull('creator.deleted_at')
            ->where(fn ($query) => $query->whereNull('quiz.idol_idx')->orWhere('idol.status', 'active'))
            ->where('quiz.created_at', '<=', $now->format('Y-m-d H:i:s.u'))
            ->orderByDesc('quiz.created_at')->orderByDesc('quiz.idx')->limit(self::LIMIT)
            ->get(['quiz.idx', 'quiz.title', 'quiz.created_at'])
            ->map(fn (object $quiz): array => [
                'idx' => (int) $quiz->idx,
                'title' => $quiz->title,
                'description' => null,
                'url' => PublicNavigation::url('quizzes.show', ['idx' => $quiz->idx]),
                'publishedAt' => CarbonImmutable::parse($quiz->created_at, 'UTC'),
                'guid' => 'urn:idolranking:quiz:'.$quiz->idx,
            ])->all();
    }

    private function description(?string $body, string $title): string
    {
        $text = Str::squish(strip_tags(html_entity_decode($body ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return Str::limit($text === '' ? $title : $text, 300);
    }

    private function text(DOMElement $parent, string $name, string $value): DOMElement
    {
        $document = $parent->ownerDocument;
        $node = $parent->appendChild($document->createElement($name));
        $value = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
        $node->appendChild($document->createTextNode($value));

        return $node;
    }
}
