<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

class InstagramCollector
{
    public static function username(?string $links, ?string $legacy = null): ?string
    {
        foreach (SocialLinks::inputUrls($links, $legacy) as $url) {
            $parts = parse_url($url);
            if (! is_array($parts) || ! in_array(strtolower($parts['host'] ?? ''), ['instagram.com', 'www.instagram.com'], true)) continue;
            $path = trim($parts['path'] ?? '', '/');
            if (str_contains($path, '/') || ! preg_match('/^[A-Za-z0-9._]{1,30}$/', $path)
                || in_array(strtolower($path), ['p', 'reel', 'reels', 'stories', 'explore'], true)) continue;
            return $path;
        }
        return null;
    }

    public function collect(object $settings, object $idol, string $username, string $token): int
    {
        $fields = 'business_discovery.username('.$username.'){' .
            'username,media.limit(1){id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,children{id,media_type,media_url}}}';
        try {
            $response = Http::withToken($token)->acceptJson()->withOptions(['allow_redirects' => false, 'proxy' => ''])
                ->connectTimeout(5)->timeout(15)
                ->get('https://graph.facebook.com/'.$settings->graph_version.'/'.$settings->account_id, ['fields' => $fields]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Meta Graph API 연결에 실패했습니다. DNS, TLS 인증서 또는 네트워크 연결을 확인해 주세요.', previous: $exception);
        }
        $body = $response->json();
        if (! $response->successful() || ! is_array($body) || isset($body['error'])) {
            $error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : [];
            $code = (int) ($error['code'] ?? 0);
            $reason = match ($code) {
                190 => '액세스 토큰이 유효하지 않거나 만료되었습니다.',
                10, 200 => '요청 계정의 권한 또는 앱 접근 권한이 부족합니다.',
                4, 17, 32, 80002 => 'Meta API 호출 한도에 도달했습니다.',
                100 => '계정 ID, API 버전 또는 조회 대상 계정 유형을 확인해 주세요.',
                default => 'Meta API가 요청을 거부했습니다.',
            };
            $detail = trim(strip_tags((string) ($error['message'] ?? '')));
            $detail = preg_replace('/access_token\s*[=:]\s*[^\s&]+/i', 'access_token=[비공개]', $detail) ?? '';
            if ($token !== '') $detail = str_replace($token, '[비공개]', $detail);
            throw new RuntimeException('Meta Graph API 오류 (HTTP '.$response->status().', 코드 '.$code.'): '
                .$reason.($detail !== '' ? ' Meta 응답: '.mb_substr($detail, 0, 220) : ''));
        }
        $discovery = $body['business_discovery'] ?? null;
        if (! is_array($discovery)) {
            throw new RuntimeException('Business Discovery에서 대상 계정을 조회하지 못했습니다. 공개 비즈니스/크리에이터 계정 여부와 앱 접근 권한을 확인해 주세요.');
        }
        if (strcasecmp((string) ($discovery['username'] ?? ''), $username) !== 0) {
            throw new RuntimeException('Instagram 계정 조회 결과가 등록된 사용자명과 일치하지 않습니다.');
        }
        $media = $discovery['media']['data'] ?? [];
        if (! is_array($media)) throw new RuntimeException('Meta 게시물 응답 형식이 올바르지 않습니다.');
        $item = $media[0] ?? null;
        if ($item === null) return 0;
        if (! is_array($item) || ! is_string($item['id'] ?? null)) {
            throw new RuntimeException('Meta 최신 게시물의 ID를 확인할 수 없습니다.');
        }
        $shortcode = self::shortcode((string) ($item['permalink'] ?? ''));
        if ($shortcode === null) throw new RuntimeException('Meta 최신 게시물의 원본 링크가 올바르지 않습니다.');
        if (DB::table('instagram_imports')->where('instagram_media_id', $item['id'])
            ->orWhere('shortcode', $shortcode)->exists()) return 0;

        return $this->import($idol, $username, $item) ? 1 : 0;
    }

    private function import(object $idol, string $username, array $item): bool
    {
        $id = $item['id'];
        $permalink = (string) ($item['permalink'] ?? '');
        $parts = parse_url($permalink);
        $shortcode = self::shortcode($permalink);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || ! in_array(strtolower($parts['host'] ?? ''), ['instagram.com', 'www.instagram.com'], true)
            || $shortcode === null) {
            throw new RuntimeException('Meta 게시물의 원본 링크가 올바르지 않습니다.');
        }
        $type = (string) ($item['media_type'] ?? '');
        if (! in_array($type, ['IMAGE', 'VIDEO', 'CAROUSEL_ALBUM'], true)) return false;
        $imageUrl = $type === 'IMAGE' ? ($item['media_url'] ?? null) : null;
        if ($type === 'CAROUSEL_ALBUM') {
            foreach (($item['children']['data'] ?? []) as $child) {
                if (($child['media_type'] ?? null) === 'IMAGE' && is_string($child['media_url'] ?? null)) {
                    $imageUrl = $child['media_url'];
                    break;
                }
            }
        }
        if ($type === 'VIDEO' && is_string($item['thumbnail_url'] ?? null)) {
            $imageUrl = $item['thumbnail_url'];
        }
        if ($type === 'IMAGE' && ! is_string($imageUrl)) throw new RuntimeException('이미지 URL이 없는 Instagram 게시물입니다.');
        $imagePath = null;
        if (is_string($imageUrl)) {
            try {
                $bytes = $this->downloadImage($imageUrl);
                $imagePath = 'storage/fan-posts/'.Str::random(40).'.'.$bytes['extension'];
                if (! Storage::disk('public')->put(substr($imagePath, strlen('storage/')), $bytes['data'])) {
                    throw new RuntimeException('Instagram 이미지를 저장하지 못했습니다.');
                }
            } catch (RuntimeException $exception) {
                if ($type !== 'VIDEO') throw $exception;
                if ($imagePath !== null) Storage::disk('public')->delete(substr($imagePath, strlen('storage/')));
                $imagePath = null; // A missing thumbnail must not prevent the original video embed.
            }
        }
        try {
            $inserted = DB::transaction(function () use ($idol, $username, $item, $id, $shortcode, $permalink, $type, $imagePath): bool {
                if (DB::table('instagram_imports')->where('instagram_media_id', $id)
                    ->orWhere('shortcode', $shortcode)->exists()) return false;
                $member = $this->dummyAuthor((int) $idol->idx);
                if ($member === null) throw new RuntimeException('활성 더미 회원이 없습니다.');
                $now = now('UTC');
                $caption = trim(strip_tags((string) ($item['caption'] ?? '')));
                $title = mb_substr('Instagram · '.$idol->name.' · '.substr((string) ($item['timestamp'] ?? ''), 0, 10), 0, 100);
                $postIdx = DB::table('fan_posts')->insertGetId([
                    'idol_idx' => $idol->idx, 'member_idx' => $member->idx, 'actor_member_idx' => $member->idx,
                    'media_type' => $type === 'VIDEO' || $imagePath === null ? 'text' : 'image', 'language_code' => null,
                    'title' => $title, 'content' => mb_substr($caption !== '' ? $caption : 'Instagram 게시물', 0, 2000),
                    'image_path' => $imagePath, 'youtube_video_id' => null,
                    'status' => 'published', 'published_at' => $now, 'view_count' => 0,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('instagram_imports')->insert([
                    'instagram_media_id' => $id, 'shortcode' => $shortcode,
                    'idol_idx' => $idol->idx, 'fan_post_idx' => $postIdx,
                    'username' => $username, 'media_type' => $type, 'permalink' => $permalink,
                    'source_published_at' => \Illuminate\Support\Carbon::parse($item['timestamp'] ?? $now)->utc(),
                    'created_at' => $now,
                ]);
                return true;
            }, 3);
        } catch (\Throwable $exception) {
            if ($imagePath !== null) Storage::disk('public')->delete(substr($imagePath, strlen('storage/')));
            throw $exception;
        }
        if (! $inserted && $imagePath !== null) Storage::disk('public')->delete(substr($imagePath, strlen('storage/')));
        return $inserted;
    }

    private static function shortcode(string $permalink): ?string
    {
        $path = parse_url($permalink, PHP_URL_PATH);
        return is_string($path) && preg_match('~^/(?:p|reel|tv)/([A-Za-z0-9_-]+)/?$~', $path, $matches)
            ? $matches[1] : null;
    }

    private function dummyAuthor(int $idolIdx): ?object
    {
        $eligible = fn () => DB::table('members')->where('is_dummy', 1)->where('member_level', 1)
            ->where('status', 'active')->whereNull('deleted_at');
        $member = $eligible()->where(fn ($query) => $query
            ->where('favorite_idol_1_idx', $idolIdx)
            ->orWhere('favorite_idol_2_idx', $idolIdx)
            ->orWhere('favorite_idol_3_idx', $idolIdx))
            ->inRandomOrder()->first(['idx']);
        if ($member !== null) return $member;
        return $eligible()->inRandomOrder()->first(['idx']);
    }

    protected function downloadImage(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['port'])
            || ! preg_match('/(?:^|\.)(?:cdninstagram\.com|fbcdn\.net)$/', $host)) {
            throw new RuntimeException('허용되지 않은 Instagram 이미지 주소입니다.');
        }
        $records = array_merge(dns_get_record($host, DNS_A) ?: [], dns_get_record($host, DNS_AAAA) ?: []);
        if ($records === []) throw new RuntimeException('Instagram 이미지 호스트의 DNS 확인에 실패했습니다.');
        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (! is_string($address) || ! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('Instagram 이미지 주소가 공개 IP가 아닙니다.');
            }
        }
        $ip = $records[0]['ip'] ?? null;
        if (! is_string($ip) || ! defined('CURLOPT_RESOLVE')) throw new RuntimeException('안전한 이미지 연결을 시작할 수 없습니다.');
        $response = Http::withOptions(['allow_redirects' => false, 'proxy' => '',
            'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ip}"]]])->connectTimeout(5)->timeout(15)->get($url);
        if (! $response->successful() || strlen($response->body()) > 5 * 1024 * 1024) {
            throw new RuntimeException('Instagram 이미지 다운로드 실패: HTTP '.$response->status().'.');
        }
        $data = $response->body();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($data);
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
        $size = getimagesizefromstring($data);
        if ($extension === null || ! $size || $size[0] < 200 || $size[1] < 200) {
            throw new RuntimeException('지원하지 않거나 너무 작은 Instagram 이미지입니다.');
        }
        return compact('data', 'extension');
    }
}
