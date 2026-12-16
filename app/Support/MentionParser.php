<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class MentionParser
{
    /**
     * Cari pengguna aktif yang disebut lewat @email / @nama / @slug.
     *
     * @return Collection<int, User>
     */
    public static function users(string $body): Collection
    {
        preg_match_all('/@([A-Za-z0-9._-]+)/', $body, $matches);

        $tokens = collect($matches[1] ?? [])->map(fn ($token) => strtolower($token))->unique();

        if ($tokens->isEmpty()) {
            return collect();
        }

        return User::query()
            ->where('is_active', true)
            ->get()
            ->filter(function (User $user) use ($tokens) {
                $localPart = strtolower(strtok((string) $user->email, '@') ?: '');
                $slug = Str::slug($user->name);
                $compact = strtolower(str_replace(' ', '', $user->name));

                return $tokens->contains($localPart) || $tokens->contains($slug) || $tokens->contains($compact);
            })
            ->values();
    }
}
