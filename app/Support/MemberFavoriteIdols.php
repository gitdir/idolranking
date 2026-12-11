<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MemberFavoriteIdols
{
    public const COLUMNS = [1 => 'favorite_idol_1_idx', 2 => 'favorite_idol_2_idx', 3 => 'favorite_idol_3_idx'];

    public static function eligible(): Builder
    {
        return DB::table('idols as i')->where('i.status', 'active')->whereIn('i.type', ['individual', 'group']);
    }

    public function saved(int $memberIdx): array
    {
        $slots = $this->savedIds($memberIdx);
        $ids = array_filter($slots);
        $cards = $ids === [] ? [] : $this->cards($this->query()->whereIn('i.idx', $ids)->orderBy('i.idx')->get());

        return array_map(fn ($id) => $cards[$id] ?? null, $slots);
    }

    public function rankedSlots(int $memberIdx): array
    {
        $slots = $this->savedIds($memberIdx);
        $cards = app(PublicRanking::class)->monthlyCards(array_filter($slots), BusinessTime::now());

        return array_map(fn ($id) => $cards[$id] ?? null, $slots);
    }

    private function savedIds(int $memberIdx): array
    {
        $member = DB::table('members')->where('idx', $memberIdx)->first(array_values(self::COLUMNS));

        return array_map(fn (string $column) => $member->{$column} ?? null, self::COLUMNS);
    }

    public function search(string $keyword): array
    {
        $keyword = mb_substr(IdolDuplicateMatcher::trimName($keyword), 0, 100);
        if ($keyword === '') {
            return [];
        }

        $query = $this->query();
        app(IdolLocalizationResolver::class)->addPublicNameSearch($query, $keyword);

        return array_values($this->cards($query->orderBy('i.name')->orderBy('i.idx')->limit(15)->get()));
    }

    public function card(int $idolIdx): ?array
    {
        return $this->cards($this->query()->where('i.idx', $idolIdx)->limit(1)->get())[$idolIdx] ?? null;
    }

    private function query(): Builder
    {
        return self::eligible()->select(['i.idx', 'i.type', 'i.gender', 'i.name', 'i.english_name', 'i.image_path'])
            ->selectSub(DB::table('idol_group_members as gm')->join('idols as g', 'g.idx', '=', 'gm.group_idx')
                ->whereColumn('gm.individual_idx', 'i.idx')->where('g.type', 'group')->where('g.status', 'active')
                ->orderBy('g.idx')->limit(1)->select('g.idx'), 'group_idx');
    }

    private function cards(Collection $idols): array
    {
        if ($idols->isEmpty()) {
            return [];
        }

        $groups = self::eligible()->whereIn('i.idx', $idols->pluck('group_idx')->filter()->unique())
            ->orderBy('i.idx')->get(['i.idx', 'i.name', 'i.english_name']);
        $names = app(IdolLocalizationResolver::class)->resolveMany($idols->concat($groups));
        [$monthStart, $nextMonthStart] = BusinessTime::month();
        $images = app(PublicRanking::class)->representativeImageUrls($idols->pluck('idx')->all(), $monthStart, $nextMonthStart);

        return $idols->mapWithKeys(fn (object $idol) => [$idol->idx => [
            'idx' => (string) $idol->idx,
            'type' => $idol->type,
            'gender' => $idol->gender,
            'name' => $names[$idol->idx]['name'],
            'category' => $names[$idol->group_idx]['name'] ?? __($idol->type === 'group' ? 'ui.group' : 'ui.idol'),
            'image_url' => $images[$idol->idx] ?? ManagedImageStorage::publicUrl($idol->image_path),
        ]])->all();
    }
}
