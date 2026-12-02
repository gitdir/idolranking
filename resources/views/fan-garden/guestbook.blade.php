@php
    $viewer = request()->attributes->get('currentMember');
    $limit = \App\Support\FanGardenGuestbook::MAX_LENGTH;
    $canReport = false;
    $canDelete = false;
@endphp
<section id="garden-guestbook" class="fan-garden-card" aria-labelledby="garden-guestbook-title">
    <h2 id="garden-guestbook-title">{{ __('fan_garden.garden_guestbook') }}</h2>
    @if ($viewer && $member)
        <form class="fan-garden-guestbook-compose" method="post"
            action="{{ route('fan-garden.guestbook.store', ['member_code' => $member->member_code]) }}"
            data-link-pattern="{{ \App\Support\FanGardenGuestbook::LINK_PATTERN }}"
            data-link-error="{{ __('fan_garden.guestbook_links_forbidden') }}"
            data-length-error="{{ __('fan_garden.guestbook_too_long', ['max' => $limit]) }}">
            @csrf
            <div class="fan-garden-guestbook-actions">
                <input type="text" id="garden-guestbook-message" name="guestbook_body" required
                    aria-label="{{ __('fan_garden.guestbook_placeholder') }}" aria-describedby="garden-guestbook-counter garden-guestbook-error"
                    placeholder="{{ __('fan_garden.guestbook_placeholder') }}" value="{{ is_string(old('guestbook_body')) ? old('guestbook_body') : '' }}">
                <button class="fan-garden-button fan-garden-button--pink" type="submit">{{ __('fan_garden.submit') }}</button>
            </div>
            <output id="garden-guestbook-counter" for="garden-guestbook-message" data-max="{{ $limit }}">0 / {{ $limit }}</output>
            <p id="garden-guestbook-error" class="fan-garden-edit-error" role="alert" @if (!$errors->has('guestbook_body')) hidden @endif>{{ $errors->first('guestbook_body') }}</p>
        </form>
    @elseif ($member)
        <button type="button" class="fan-garden-button" data-sign-in-open
            data-sign-in-return-url="{{ request()->fullUrl() }}" aria-haspopup="dialog" aria-controls="sign-in-modal">{{ __('ui.sign_in') }}</button>
    @endif
    @if ($guestbook?->isNotEmpty())
        <p class="fan-detail-comment-message" data-fan-post-report-success role="status" hidden></p>
        <ul @class(['fan-detail-comment-list', 'fan-detail-comment-list--has-pagination' => $guestbook->hasPages()])>
            @foreach ($guestbook as $entry)
                @php
                    $mayReport = $viewer && (int) $viewer->idx !== (int) $entry->author_member_idx;
                    $mayDelete = \App\Support\FanGardenGuestbook::mayDelete($viewer, (int) $member->idx, (int) $entry->author_member_idx);
                    $canReport = $canReport || $mayReport;
                    $canDelete = $canDelete || $mayDelete;
                    $routeParams = ['member_code' => $member->member_code, 'entry' => $entry->idx];
                    $postedAt = \Illuminate\Support\Carbon::parse($entry->created_at, 'UTC');
                @endphp
                <li>
                    <x-member-avatar :member-code="$entry->member_code" :nickname="$entry->nickname ?? ''"
                        :image-url="\App\Support\ManagedImageStorage::publicUrl($entry->profile_image_path)" />
                    <div class="fan-detail-comment-content">
                        <div class="fan-detail-comment-heading">
                            <h3><x-member-link :member-code="$entry->member_code" class="fan-detail-author-name">{{ $entry->nickname }}</x-member-link>
                                <time class="fan-detail-time" datetime="{{ $postedAt->toIso8601String() }}">{{ $postedAt->diffForHumans() }}</time></h3>
                            @if ($mayReport)
                                <button class="fan-detail-comment-report" type="button" data-comment-report-open data-signed-in="true"
                                    data-report-title="{{ __('ui.report_comment') }}" data-endpoint="{{ route('fan-garden.guestbook.report', $routeParams) }}"
                                    aria-haspopup="dialog" aria-controls="fan-post-report-modal">{{ __('ui.report') }}</button>
                            @endif
                            @if ($mayDelete)
                                <button class="fan-detail-comment-delete" type="button" data-guestbook-delete="{{ route('fan-garden.guestbook.destroy', $routeParams) }}"
                                    aria-haspopup="dialog" aria-controls="garden-guestbook-delete">{{ __('ui.delete_comment') }}</button>
                            @endif
                            @if ($viewer && (int) $viewer->member_level === 10 && (int) $viewer->is_dummy === 0 && (int) $entry->author_member_idx !== (int) $viewer->idx && (int) $entry->author_member_level !== 10)
                                <button class="fan-detail-comment-delete" type="button" data-guestbook-delete="{{ route('fan-garden.guestbook.suspend', $routeParams) }}"
                                    data-confirm="{{ __('ui.suspend_confirm') }}" data-action-label="{{ __('ui.suspend_account') }}"
                                    aria-haspopup="dialog" aria-controls="garden-guestbook-delete">{{ __('ui.suspend_account') }}</button>
                            @endif
                        </div>
                        <p>{{ $entry->body }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    @elseif ($member)
        <p class="fan-garden-note">{{ __('fan_garden.guestbook_empty') }}</p>
    @endif
    @if ($guestbook)
        <x-number-pagination :paginator="$guestbook" :window="0" :label="__('fan_garden.garden_guestbook')" />
    @endif
    @if ($canReport)
        <x-comment-report-dialog :title="__('ui.report_comment')" :comment-only="true" />
    @endif
    @if ($canDelete)
        <x-confirmation-dialog id="garden-guestbook-delete" title-id="garden-guestbook-delete-title">
            <p id="garden-guestbook-delete-title">{{ __('js.confirm_delete_comment') }}</p>
            <form method="post" class="drawer-logout-actions">
                @csrf
                @method('DELETE')
                <button type="button" data-guestbook-delete-cancel autofocus>{{ __('ui.cancel') }}</button>
                <button type="submit">{{ __('ui.delete_comment') }}</button>
            </form>
        </x-confirmation-dialog>
    @endif
</section>
