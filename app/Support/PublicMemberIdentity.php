<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

final class PublicMemberIdentity
{
    public static function visibleAuthor(Builder $query, string $alias): Builder
    {
        return $query->where(function (Builder $identity) use ($alias): void {
            $identity->where(function (Builder $active) use ($alias): void {
                $active->where($alias.'.member_level', '>', 0)
                    ->where($alias.'.status', 'active')->whereNull($alias.'.deleted_at');
            })->orWhere(function (Builder $withdrawn) use ($alias): void {
                $withdrawn->where($alias.'.member_level', 0)
                    ->where($alias.'.status', 'inactive')->whereNotNull($alias.'.deleted_at');
            });
        });
    }

    public static function name(?string $nickname): string
    {
        return $nickname ?? __('withdrawal.deleted_member');
    }

    public static function code(?string $nickname, ?string $memberCode): ?string
    {
        return $nickname === null ? null : $memberCode;
    }
}
