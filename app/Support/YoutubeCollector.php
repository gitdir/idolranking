<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use RuntimeException;

final class YoutubeCollector
{
    public static function channelUrl(?string $links, ?string $legacy = null): ?string
    {
        foreach (SocialLinks::inputUrls($links, $legacy) as $url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
            $path = preg_replace('~/(?:videos|shorts|streams|featured)$~i', '', $path);
            if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)
                && preg_match('~^(?:channel/UC[A-Za-z0-9_-]{22}|@[A-Za-z0-9._-]{3,30}|(?:user|c)/[A-Za-z0-9._-]+)$~', $path)) {
                return $url;
            }
        }
        return null;
    }

    /** @return array{status:string,message:string,video_id:?string,fan_post_idx:?int} */
    public function collect(object $idol, string $url, string $key): array
    {
        $channel = $this->channel($idol, $url, $key);
        $playlist = $this->request('playlistItems', [
            'part' => 'contentDetails,status', 'playlistId' => $channel->uploads_playlist_id, 'maxResults' => 10,
        ], $key);
        $ids = [];
        foreach ($playlist['items'] ?? [] as $item) {
            $id = $item['contentDetails']['videoId'] ?? null;
            if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)
                && ($item['status']['privacyStatus'] ?? null) === 'public') $ids[] = $id;
        }
        if ($ids === []) return $this->skipped('공개된 최신 영상이 없습니다.');

        $videos = $this->request('videos', [
            'part' => 'snippet,status,contentDetails', 'id' => implode(',', $ids), 'maxResults' => 10,
        ], $key);
        $byId = [];
        foreach ($videos['items'] ?? [] as $video) $byId[$video['id'] ?? ''] = $video;
        foreach ($ids as $id) {
            $video = $byId[$id] ?? null;
            if (! is_array($video) || ($video['snippet']['channelId'] ?? null) !== $channel->channel_id
                || ($video['status']['privacyStatus'] ?? null) !== 'public'
                || ($video['status']['embeddable'] ?? false) !== true
                || ($video['status']['uploadStatus'] ?? null) !== 'processed') continue;
            if (($video['contentDetails']['contentRating']['ytRating'] ?? null) === 'ytAgeRestricted') continue;
            $regions = $video['contentDetails']['regionRestriction'] ?? [];
            if (array_key_exists('allowed', $regions) && $regions['allowed'] === []) continue;
            if ($this->exists($id)) continue;

            $postIdx = $this->register($idol, $channel->channel_id, $video);
            if ($postIdx !== null) return [
                'status' => 'success', 'message' => $idol->name.'의 YouTube 영상 1건을 등록했습니다.',
                'video_id' => $id, 'fan_post_idx' => $postIdx,
            ];
        }
        return $this->skipped('최근 10개 영상 중 등록 가능한 새 공개 영상이 없습니다.');
    }

    private function channel(object $idol, string $url, string $key): object
    {
        $cached = DB::table('youtube_channels')->where('idol_idx', $idol->idx)->first();
        if ($cached !== null && $cached->source_url === $url) return $cached;

        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $path = preg_replace('~/(?:videos|shorts|streams|featured)$~i', '', $path);
        $parts = explode('/', $path);
        $filter = str_starts_with($path, '@') ? ['forHandle' => $path]
            : match ($parts[0]) {
                'channel' => ['id' => $parts[1]],
                'user' => ['forUsername' => $parts[1]],
                'c' => $this->legacyChannelFilter($parts[1], $key),
            };
        $response = $this->request('channels', ['part' => 'contentDetails,snippet', ...$filter], $key);
        $item = $response['items'][0] ?? null;
        $channelId = $item['id'] ?? null;
        $uploadsId = $item['contentDetails']['relatedPlaylists']['uploads'] ?? null;
        if (! is_string($channelId) || ! preg_match('/^UC[A-Za-z0-9_-]{22}$/', $channelId)
            || ! is_string($uploadsId) || $uploadsId === '') {
            throw new RuntimeException('YouTube 채널 또는 업로드 목록을 확인할 수 없습니다: '.$idol->name);
        }
        DB::table('youtube_channels')->updateOrInsert(['idol_idx' => $idol->idx], [
            'source_url' => $url, 'channel_id' => $channelId,
            'uploads_playlist_id' => $uploadsId, 'resolved_at' => now('UTC'),
        ]);
        return (object) ['channel_id' => $channelId, 'uploads_playlist_id' => $uploadsId];
    }

    private function legacyChannelFilter(string $slug, string $key): array
    {
        // A custom /c/ URL has no direct channels.list filter. Resolve once and cache the verified ID.
        $search = $this->request('search', [
            'part' => 'snippet', 'q' => $slug, 'type' => 'channel', 'maxResults' => 5,
        ], $key);
        $ids = array_values(array_filter(array_map(
            fn ($item) => $item['id']['channelId'] ?? null, $search['items'] ?? []
        ), 'is_string'));
        if ($ids === []) throw new RuntimeException('기존 YouTube 채널 주소를 찾을 수 없습니다. 채널 ID 주소로 수정해 주세요.');
        $channels = $this->request('channels', [
            'part' => 'snippet', 'id' => implode(',', $ids),
        ], $key);
        foreach ($channels['items'] ?? [] as $item) {
            if (strcasecmp((string) ($item['snippet']['customUrl'] ?? ''), $slug) === 0
                || strcasecmp(ltrim((string) ($item['snippet']['customUrl'] ?? ''), '@'), $slug) === 0) {
                return ['id' => $item['id']];
            }
        }
        throw new RuntimeException('기존 YouTube 채널 주소를 정확히 확인할 수 없습니다. 채널 ID 주소로 수정해 주세요.');
    }

    private function request(string $resource, array $parameters, string $key): array
    {
        try {
            $response = Http::acceptJson()->withHeaders(['X-Goog-Api-Key' => $key])
                ->withOptions(['allow_redirects' => false, 'proxy' => ''])
                ->connectTimeout(5)->timeout(15)
                ->get('https://www.googleapis.com/youtube/v3/'.$resource, $parameters);
        } catch (ConnectionException) {
            throw new RuntimeException('YouTube API 연결에 실패했습니다. DNS와 TLS 연결을 확인해 주세요.');
        }
        $body = $response->json();
        if (! $response->successful() || ! is_array($body)) {
            $reason = $body['error']['errors'][0]['reason'] ?? '';
            $message = match ($reason) {
                'quotaExceeded', 'dailyLimitExceeded', 'rateLimitExceeded' => 'YouTube API 할당량을 초과했습니다.',
                'keyInvalid', 'badRequest', 'accessNotConfigured', 'forbidden' => 'API 키와 YouTube Data API v3 활성화 상태를 확인해 주세요.',
                default => 'YouTube API 요청에 실패했습니다.',
            };
            throw new RuntimeException($message.' (HTTP '.$response->status().', 오류 '.$this->safeReason($reason).')');
        }
        return $body;
    }

    private function safeReason(mixed $reason): string
    {
        return is_string($reason) && preg_match('/^[A-Za-z]{1,40}$/', $reason) ? $reason : 'unknown';
    }

    private function exists(string $id): bool
    {
        return DB::table('youtube_imports')->where('video_id', $id)->exists()
            || DB::table('fan_posts')->where('youtube_video_id', $id)->exists();
    }

    private function register(object $idol, string $channelId, array $video): ?int
    {
        if ($this->exists($video['id'])) return null;
        $description = trim(strip_tags((string) ($video['snippet']['description'] ?? '')));
        $languageCode = app(AutomaticFanPostLanguageDetector::class)->detectOrKorean($description);
        return DB::transaction(function () use ($idol, $channelId, $video, $description, $languageCode): ?int {
            $id = $video['id'];
            if ($this->exists($id)) return null;
            $author = AutomatedFanPostAuthor::forIdol((int) $idol->idx);
            if ($author === null) throw new RuntimeException('활성 더미 회원이 없어 영상을 등록할 수 없습니다.');
            $now = now('UTC');
            $snippet = $video['snippet'];
            $publishedAt = Carbon::parse($snippet['publishedAt'] ?? $now)->utc();
            $thumbnails = $snippet['thumbnails'] ?? [];
            $thumbnail = $thumbnails['maxres']['url'] ?? $thumbnails['high']['url']
                ?? $thumbnails['medium']['url'] ?? $thumbnails['default']['url'] ?? null;
            $title = FanPostTitle::make($description, $idol->name, $snippet['title'] ?? null);
            $postIdx = \App\Support\PublicIdentifier::insertFanPost([
                'idol_idx' => $idol->idx, 'member_idx' => $author->idx, 'actor_member_idx' => $author->idx,
                'media_type' => 'youtube', 'language_code' => FanPostLanguages::forMemberCountry($author->country_code) ?? $languageCode,
                'language_is_auto' => 1, 'title' => $title,
                'content' => mb_substr(FanPostTitle::displayContent($title, $description), 0, 2000), 'image_path' => null,
                'youtube_video_id' => $id, 'status' => 'published', 'published_at' => $now,
                'view_count' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('youtube_imports')->insert([
                'video_id' => $id, 'idol_idx' => $idol->idx, 'fan_post_idx' => $postIdx,
                'channel_id' => $channelId, 'source_published_at' => $publishedAt,
                'thumbnail_url' => $thumbnail, 'thumbnail_metadata' => json_encode($thumbnails, JSON_UNESCAPED_SLASHES),
                'created_at' => $now,
            ]);
            return $postIdx;
        }, 3);
    }

    private function skipped(string $message): array
    {
        return ['status' => 'skipped', 'message' => $message, 'video_id' => null, 'fan_post_idx' => null];
    }
}
