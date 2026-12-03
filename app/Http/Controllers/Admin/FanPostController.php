<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminActivityLogger;
use App\Support\ManagedImageStorage;
use App\Support\PublicRanking;
use App\Support\PublicRssFeed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FanPostController extends Controller
{
    public function excludeCurrentCover(Request $request, PublicRanking $ranking, int $idx)
    {
        $adminIdx = $this->actualAdminIdx($request);
        $data = $request->validate(['fan_post_idx' => ['required', 'integer', 'min:1']]);

        $image = DB::transaction(function () use ($idx, $data, $adminIdx, $ranking): array {
            $idol = DB::table('idols')->where('idx', $idx)->where('status', 'active')
                ->lockForUpdate()->first(['image_path']);
            abort_if($idol === null, 404);

            $post = DB::table('fan_posts')->where('idx', $data['fan_post_idx'])
                ->where('idol_idx', $idx)->whereNull('deleted_at')->lockForUpdate()
                ->first(['idx', 'title', 'is_cover_excluded']);
            abort_if($post === null || $post->is_cover_excluded, 409);

            $profileImage = ManagedImageStorage::publicUrl($idol->image_path);
            $current = $ranking->representativeImageEntries($idx, $profileImage, 1)[0];
            abort_unless(($current['fan_post_idx'] ?? null) === (int) $post->idx, 409);

            $this->setCoverExcluded($post, true, $adminIdx);

            return $ranking->representativeImageEntries($idx, $profileImage, 1)[0];
        });

        if (isset($image['fan_post_idx'])) {
            $image['fan_post_idx'] = (string) $image['fan_post_idx'];
        }

        return response()->json($image);
    }

    public function updateCoverEligibility(Request $request, int $idx)
    {
        $adminIdx = $this->actualAdminIdx($request);
        $data = $request->validate(['excluded' => ['required', 'boolean']]);
        $excluded = (bool) $data['excluded'];
        $target = DB::table('fan_posts')->where('idx', $idx)->whereNull('deleted_at')->first(['idol_idx']);
        abort_if($target === null, 404);

        DB::transaction(function () use ($idx, $target, $excluded, $adminIdx): void {
            if ($target->idol_idx !== null) {
                DB::table('idols')->where('idx', $target->idol_idx)->lockForUpdate()->first(['idx']);
            }
            $post = DB::table('fan_posts')->where('idx', $idx)->where('idol_idx', $target->idol_idx)
                ->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'title', 'is_cover_excluded']);
            abort_if($post === null, 409);

            $this->setCoverExcluded($post, $excluded, $adminIdx);
        });

        return back();
    }

    private function actualAdminIdx(Request $request): int
    {
        $actor = $request->attributes->get('currentMember');
        abort_unless($actor && (int) $actor->member_level === 10 && ! $actor->is_dummy, 403);

        return (int) $actor->idx;
    }

    private function setCoverExcluded(object $post, bool $excluded, int $adminIdx): void
    {
        if ((bool) $post->is_cover_excluded === $excluded) {
            return;
        }

        DB::table('fan_posts')->where('idx', $post->idx)->update(['is_cover_excluded' => (int) $excluded]);
        AdminActivityLogger::record($adminIdx, $excluded ? 'fan_post_cover_excluded' : 'fan_post_cover_restored',
            'fan_post', (int) $post->idx, null, $post->title);
    }

    public function destroy(Request $request, string $idx)
    {
        DB::transaction(function () use ($request, $idx): void {
            $post = DB::table('fan_posts')->where('idx', $idx)->whereNull('deleted_at')
                ->lockForUpdate()->first(['idx']);
            abort_if($post === null, 404);

            // Keep media and related histories, as with an author's own deletion.
            DB::table('fan_posts')->where('idx', $post->idx)->update([
                'deleted_at' => now(), 'updated_at' => now(),
            ]);
            DB::afterCommit([PublicRssFeed::class, 'invalidate']);
            AdminActivityLogger::record((int) $request->attributes->get('currentMember')->idx,
                'fan_post_deleted', 'fan_post', (int) $post->idx, null, '관리자가 팬 포스트 삭제');
        });

        return redirect()->route('fan-posts.index')->with('global_notification', [
            'title' => __('ui.delete_fan_post'),
            'message' => __('ui.fan_post_deleted'),
            'type' => 'success',
        ]);
    }

    public function __invoke(Request $request)
    {
        $allowed=['title'=>'p.title','views'=>'p.view_count','likes'=>'likes','comments'=>'comments','created_at'=>'p.created_at','status'=>'p.status'];
        $sort=array_key_exists($request->query('sort'),$allowed)?$request->query('sort'):'created_at'; $direction=$request->query('direction')==='asc'?'asc':'desc';
        $search=trim($request->string('q')->toString());
        $posts=DB::table('fan_posts as p')->join('members as m','m.idx','=','p.member_idx')->whereNull('p.deleted_at')
            ->when($search!=='',fn($q)=>$q->where(fn($n)=>$n->where('p.title','like','%'.$search.'%')->orWhere('m.nickname','like','%'.$search.'%')))
            ->select('p.idx','p.title','p.view_count','p.status','p.is_cover_excluded','p.created_at','m.nickname')
            ->selectSub(DB::table('fan_post_likes as l')->selectRaw('COUNT(*)')->whereColumn('l.fan_post_idx','p.idx'),'likes')
            ->selectSub(DB::table('fan_post_comments as c')->selectRaw('COUNT(*)')->whereColumn('c.fan_post_idx','p.idx')->whereNull('c.deleted_at'),'comments')
            ->orderBy($allowed[$sort],$direction)->orderByDesc('p.idx')->paginate(20)->withQueryString();
        return view('admin.fan-posts.index',compact('posts','search','sort','direction'));
    }
}
