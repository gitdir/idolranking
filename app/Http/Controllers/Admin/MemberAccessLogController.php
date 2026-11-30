<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Countries;
use App\Support\VisitorStatistics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberAccessLogController extends Controller
{
    public function __invoke(Request $request)
    {
        $loginState = in_array($request->query('login_state'), ['member', 'guest', 'bot'], true)
            ? $request->query('login_state')
            : 'all';
        $memberSearch = trim($request->string('member')->toString());
        $ipSearch = trim($request->string('ip')->toString());
        $countries = Countries::all();
        $requestedCountry = $request->query('country');
        $countryFilter = $requestedCountry === 'unknown' || is_string($requestedCountry) && array_key_exists($requestedCountry, $countries)
            ? $requestedCountry : 'all';
        $startDate = $this->validDate($request->query('start_date'));
        $endDate = $this->validDate($request->query('end_date'));
        $utcStart = $startDate ? VisitorStatistics::utcRange($startDate, $startDate)[0] : null;
        $utcEnd = $endDate ? VisitorStatistics::utcRange($endDate, $endDate)[1] : null;

        // Request sort values never reach ORDER BY without this whitelist.
        $allowedSorts = [
            'created_at' => 'log.created_at',
            'login_state' => 'log.member_idx',
            'member' => 'member.nickname',
            'ip' => 'log.ip_address',
        ];
        $sort = array_key_exists($request->query('sort'), $allowedSorts) ? $request->query('sort') : 'created_at';
        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        $logs = DB::table('member_access_logs as log')
            ->leftJoin('members as member', 'member.idx', '=', 'log.member_idx')
            ->when($loginState === 'member', fn ($query) => $query->where('log.is_bot', 0)->whereNotNull('log.member_idx'))
            ->when($loginState === 'guest', fn ($query) => $query->where('log.is_bot', 0)->whereNull('log.member_idx'))
            ->when($loginState === 'bot', fn ($query) => $query->where('log.is_bot', 1))
            ->when($memberSearch !== '', fn ($query) => $query->where(function ($inner) use ($memberSearch) {
                $inner->where('member.nickname', 'like', '%'.$memberSearch.'%')
                    ->orWhere('member.email', 'like', '%'.$memberSearch.'%');
            }))
            ->when($ipSearch !== '', fn ($query) => $query->where('log.ip_address', 'like', '%'.$ipSearch.'%'))
            ->when($countryFilter === 'unknown', fn ($query) => $query->whereNull('log.country_code'))
            ->when($countryFilter !== 'all' && $countryFilter !== 'unknown', fn ($query) => $query->where('log.country_code', $countryFilter))
            ->when($utcStart, fn ($query) => $query->where('log.created_at', '>=', $utcStart))
            ->when($utcEnd, fn ($query) => $query->where('log.created_at', '<', $utcEnd))
            ->select('log.*', 'member.nickname', 'member.email')
            ->orderBy($allowedSorts[$sort], $direction)
            ->orderByDesc('log.idx')
            ->paginate(50)
            ->withQueryString();

        return view('admin.member-access-logs.index', compact(
            'logs', 'loginState', 'memberSearch', 'ipSearch', 'countryFilter', 'countries', 'startDate', 'endDate', 'sort', 'direction'
        ));
    }

    private function validDate(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
