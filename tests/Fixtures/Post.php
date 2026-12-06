<?php

namespace Soukar\Larepo\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    protected $table = 'posts';

    protected $fillable = ['title', 'status', 'views'];

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'post_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopeMinViews(Builder $query, int $min, ?string $status = null): Builder
    {
        $query->where('views', '>=', $min);

        if ($status !== null) {
            $query->where('status', $status);
        }

        return $query;
    }
}
