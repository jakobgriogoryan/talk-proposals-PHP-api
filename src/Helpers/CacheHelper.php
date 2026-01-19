<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Cache\CacheManager;

final class CacheHelper
{
    private const PREFIX_TAGS = 'tags';
    private const PREFIX_TOP_RATED = 'top_rated_proposals';
    private const PREFIX_USER = 'user';
    private const PREFIX_PROPOSAL = 'proposal';
    private const TTL_TAGS = 3600;
    private const TTL_TOP_RATED = 900;
    private const TTL_USER = 300;
    private const TTL_PROPOSAL = 1800;

    public static function tagsKey(?string $search = null): string
    {
        $key = self::PREFIX_TAGS;
        if ($search !== null) {
            $key .= ':search:' . md5($search);
        }
        return $key;
    }

    public static function topRatedKey(int $limit = 10): string
    {
        return self::PREFIX_TOP_RATED . ':limit:' . $limit;
    }

    public static function userKey(int $userId): string
    {
        return self::PREFIX_USER . ':' . $userId;
    }

    public static function proposalKey(int $proposalId): string
    {
        return self::PREFIX_PROPOSAL . ':' . $proposalId;
    }

    public static function rememberTags(CacheManager $cache, callable $callback, ?string $search = null): mixed
    {
        return $cache->remember(self::tagsKey($search), $callback, self::TTL_TAGS);
    }

    public static function rememberTopRated(CacheManager $cache, callable $callback, int $limit = 10): mixed
    {
        return $cache->remember(self::topRatedKey($limit), $callback, self::TTL_TOP_RATED);
    }

    public static function rememberUser(CacheManager $cache, callable $callback, int $userId): mixed
    {
        return $cache->remember(self::userKey($userId), $callback, self::TTL_USER);
    }

    public static function forgetTags(CacheManager $cache, ?string $search = null): void
    {
        // Always clear the main tags cache (no search)
        $cache->forget(self::tagsKey());
        
        // Also clear the specific search cache if provided
        if ($search !== null) {
            $cache->forget(self::tagsKey($search));
        }
        
        // Note: We can't easily clear all search variants, but clearing the main cache
        // is sufficient since most requests use the default (no search)
    }

    public static function forgetTopRated(CacheManager $cache, int $limit = 10): void
    {
        $cache->forget(self::topRatedKey($limit));
    }

    public static function forgetUser(CacheManager $cache, int $userId): void
    {
        $cache->forget(self::userKey($userId));
    }

    public static function forgetProposal(CacheManager $cache, int $proposalId): void
    {
        $cache->forget(self::proposalKey($proposalId));
    }

    public static function forgetProposalRelated(CacheManager $cache, int $proposalId): void
    {
        self::forgetProposal($cache, $proposalId);
        self::forgetTopRated($cache, 10);
    }

    public static function forgetUserRelated(CacheManager $cache, int $userId): void
    {
        self::forgetUser($cache, $userId);
        self::forgetTopRated($cache, 10);
    }
}
