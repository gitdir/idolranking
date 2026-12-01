@props(['memberCode' => null, 'nickname', 'imageUrl'])

<x-member-link :$memberCode :label="__('ui.member_fan_posts_label', ['name' => $nickname])" class="member-post-avatar-link">
    <img class="member-post-avatar" src="{{ $imageUrl }}" width="136" height="136" alt="{{ __('ui.profile_image_alt', ['name' => $nickname]) }}">
</x-member-link>
