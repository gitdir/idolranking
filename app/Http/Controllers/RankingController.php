<?php

namespace App\Http\Controllers;

use App\Support\BusinessTime;
use App\Support\PublicNavigation;
use App\Support\PublicRanking;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class RankingController extends Controller
{
    public function __invoke(Request $request, string $type, PublicRanking $publicRanking): View|JsonResponse
    {
        abort_unless(in_array($type, ['idol', 'group'], true), 404);

        $gender = in_array($request->query('gender'), ['boy', 'girl'], true) ? $request->query('gender') : 'all';
        $currentMonth = now(BusinessTime::ZONE)->startOfMonth();
        $minimumMonth = Carbon::createFromFormat('Y-m-d', config('ranking.minimum_month').'-01', BusinessTime::ZONE)->startOfDay();
        $month = $this->month($request->query('month'), $currentMonth, $minimumMonth);
        $databaseGender = match ($gender) { 'boy' => 'male', 'girl' => 'female', default => null };
        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $isBatch = $page > 1 && $request->expectsJson();
        $asOf = $this->snapshotTime($isBatch ? $request->query('ranking_snapshot') : null);
        [$paginator, $leaderHearts] = $publicRanking->rankingPage(
            $type === 'idol' ? 'individual' : 'group', $databaseGender, $month, $page, $asOf,
        );
        abort_if(!$isBatch && $page > $paginator->lastPage(), 404);

        $monthValue = $month->format('Y-m');
        $rankingRoute = 'ranking.'.$type;
        $paginator->withPath(PublicNavigation::url($rankingRoute))->appends(['gender' => $gender, 'month' => $monthValue]);
        $nextBatchUrl = $paginator->hasMorePages() ? PublicNavigation::url($rankingRoute, [
            'gender' => $gender,
            'month' => $monthValue,
            'page' => $page + 1,
            'ranking_snapshot' => $asOf->format('U.u'),
        ]) : null;

        $idols = $paginator->items();
        $featured = $paginator->onFirstPage() ? ($idols[0] ?? null) : null;
        $rows = [
            'rankedRows' => $featured ? array_slice($idols, 1) : $idols,
            'firstRank' => $featured ? 2 : ($paginator->firstItem() ?? 1),
            'leaderHearts' => $leaderHearts,
            'monthValue' => $monthValue,
        ];
        if ($isBatch) {
            return response()->json([
                'html' => view('rankings.rows', $rows)->render(),
                'nextUrl' => $nextBatchUrl,
            ], headers: ['Cache-Control' => 'private, no-store', 'Vary' => 'Accept']);
        }

        $topVoters = $featured ? $publicRanking->topVoters((int) $featured['idx'], $month) : [];

        $canonicalParameters = [];
        if ($gender !== 'all') $canonicalParameters['gender'] = $gender;
        if (!$month->equalTo($currentMonth)) $canonicalParameters['month'] = $monthValue;
        if ($page > 1) $canonicalParameters['page'] = $page;
        $rankingTitle = PublicNavigation::pageLocale($request) !== null
            ? __('seo.ranking_'.$type)
            : ($type === 'idol' ? __('ui.idol') : __('ui.group')).' '.__('ui.ranking');
        $rankingUrl = PublicNavigation::url($rankingRoute, $canonicalParameters);

        return view('rankings.index', [
            ...$rows,
            'title' => $rankingTitle,
            'theme' => $type === 'idol' ? 'blue' : 'pink',
            'activeMenu' => 'ranking-'.$type,
            'rankingType' => $type,
            'gender' => $gender,
            'month' => $month,
            'monthLabel' => $month->format('Y.m'),
            'previousMonth' => $month->gt($minimumMonth) ? $month->copy()->subMonth()->format('Y-m') : null,
            'nextMonth' => $month->lt($currentMonth) ? $month->copy()->addMonth()->format('Y-m') : null,
            'idols' => $idols,
            'paginator' => $paginator,
            'nextBatchUrl' => $nextBatchUrl,
            'featured' => $featured,
            'topVoters' => $topVoters,
            'featuredCountries' => $featured
                ? $publicRanking->supportingCountries((int) $featured['idx'], $month, $featured['hearts']) : [],
            'featuredLead' => $featured && isset($idols[1]) ? $featured['hearts'] - $idols[1]['hearts'] : null,
            'featuredMonth' => $month->copy()->locale(app()->getLocale())->translatedFormat('F'),

            'seo' => [
                'title' => $rankingTitle.' | IDOL RANKING',
                'description' => $rankingTitle.' — '.__('seo.description'),
                'url' => $rankingUrl,
                'canonical_query' => $canonicalParameters,
            ],
            'structuredData' => \App\Support\StructuredData::ranking(
                $rankingTitle, $rankingUrl, $idols, $type, $paginator->firstItem() ?? 1
            ),
        ]);
    }

    private function snapshotTime(mixed $value): CarbonImmutable
    {
        $now = BusinessTime::now()->utc();
        if ($value === null) {
            return $now;
        }

        abort_unless(is_string($value) && preg_match('/^\d{10}\.\d{6}$/D', $value), 422);
        $snapshot = CarbonImmutable::createFromTimestampUTC($value);
        abort_if($snapshot->gt($now), 422);

        return $snapshot;
    }

    private function month(mixed $value, Carbon $currentMonth, Carbon $minimumMonth): Carbon
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $matches)) {
            return $currentMonth;
        }

        $month = Carbon::create((int) $matches[1], (int) $matches[2], 1, 0, 0, 0, BusinessTime::ZONE)->startOfDay();
        if ($month->gt($currentMonth)) return $currentMonth;
        if ($month->lt($minimumMonth) && $currentMonth->gte($minimumMonth)) return $minimumMonth;

        return $month;
    }
}
