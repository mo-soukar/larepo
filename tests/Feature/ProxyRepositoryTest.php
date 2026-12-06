<?php

namespace Soukar\Larepo\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Soukar\Larepo\Interfaces\RepositoryHasRelatedModels;
use Soukar\Larepo\Interfaces\ShouldCache;
use Soukar\Larepo\Repositories\ProxyRepository;
use Soukar\Larepo\Repositories\Repository;
use Soukar\Larepo\Services\DataLimitService;
use Soukar\Larepo\Tests\Fixtures\Comment;
use Soukar\Larepo\Tests\Fixtures\Post;
use Soukar\Larepo\Tests\TestCase;

class ProxyRepositoryTest extends TestCase
{
    private ProxyRepository $postProxy;
    private ProxyRepository $commentProxy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();

        $postRepo = new CachedPostRepository(new Post());
        $this->postProxy = new ProxyRepository($postRepo, new Post());

        $commentRepo = new CachedCommentRepository(new Comment());
        $this->commentProxy = new ProxyRepository($commentRepo, new Comment());
    }

    public function test_find_by_id_does_not_collide_for_different_relations(): void
    {
        $post = Post::create(['title' => 'Cached Post', 'status' => 'published', 'views' => 10]);
        Comment::create(['post_id' => $post->id, 'body' => 'First comment', 'approved' => true]);

        $withoutRelations = $this->postProxy->findById($post->id);
        $this->assertFalse($withoutRelations->relationLoaded('comments'));

        $withRelations = $this->postProxy->findById($post->id, ['comments']);
        $this->assertTrue($withRelations->relationLoaded('comments'));
        $this->assertCount(1, $withRelations->comments);
    }

    public function test_find_where_does_not_collide_for_different_relations(): void
    {
        $post = Post::create(['title' => 'Unique', 'status' => 'published', 'views' => 10]);
        Comment::create(['post_id' => $post->id, 'body' => 'C1', 'approved' => true]);

        $first = $this->postProxy->findWhere(['title' => 'Unique']);
        $this->assertFalse($first->relationLoaded('comments'));

        $second = $this->postProxy->findWhere(['title' => 'Unique'], ['comments']);
        $this->assertTrue($second->relationLoaded('comments'));
        $this->assertCount(1, $second->comments);
    }

    public function test_get_where_caches_parameterized_scopes_and_closure_relations_without_collision(): void
    {
        $post = Post::create(['title' => 'Scoped', 'status' => 'published', 'views' => 50]);
        Comment::create(['post_id' => $post->id, 'body' => 'Approved', 'approved' => true]);
        Comment::create(['post_id' => $post->id, 'body' => 'Pending', 'approved' => false]);

        // Parameterized scopes must not crash with Array to string conversion
        $res1 = $this->postProxy->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            scopes: ['minViews' => [20, 'published']]
        );
        $this->assertCount(1, $res1);

        // Second call hits cache (0 queries executed)
        DB::enableQueryLog();
        DB::flushQueryLog();
        $res2 = $this->postProxy->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            scopes: ['minViews' => [20, 'published']]
        );
        $this->assertCount(1, $res2);
        $this->assertCount(0, DB::getQueryLog());

        // Closure-constrained relations with different captured vars must not collide
        $approvedFlag = true;
        $withApproved = $this->postProxy->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            relations: ['comments' => fn ($q) => $q->where('approved', $approvedFlag)]
        );
        $this->assertCount(1, $withApproved->first()->comments);
        $this->assertSame('Approved', $withApproved->first()->comments->first()->body);

        $approvedFlag = false;
        $withPending = $this->postProxy->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            relations: ['comments' => fn ($q) => $q->where('approved', $approvedFlag)]
        );
        $this->assertCount(1, $withPending->first()->comments);
        $this->assertSame('Pending', $withPending->first()->comments->first()->body);
    }

    public function test_get_data_respects_eager_loads_in_cache_key(): void
    {
        $post = Post::create(['title' => 'Eager', 'status' => 'published', 'views' => 1]);
        Comment::create(['post_id' => $post->id, 'body' => 'Hi', 'approved' => true]);

        $limit = new DataLimitService(DataLimitService::ALL);
        $plain = $this->postProxy->getData(Post::query(), $limit);
        $this->assertFalse($plain->first()->relationLoaded('comments'));

        $eager = $this->postProxy->getData(Post::query()->with('comments'), $limit);
        $this->assertTrue($eager->first()->relationLoaded('comments'));
    }

    public function test_delete_flushes_cache_after_deletion_and_related_models_flush_parent_cache(): void
    {
        $post = Post::create(['title' => 'Parent', 'status' => 'published', 'views' => 1]);
        $this->postProxy->findById($post->id, ['comments']);

        // Adding a comment flushes Post cache via RepositoryHasRelatedModels
        $this->commentProxy->add(['post_id' => $post->id, 'body' => 'New', 'approved' => true]);

        $refetched = $this->postProxy->findById($post->id, ['comments']);
        $this->assertCount(1, $refetched->comments);

        // Deleting nonexistent ID does not flush valid cache
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->assertFalse($this->postProxy->delete('999999'));
        $cachedAgain = $this->postProxy->findById($post->id, ['comments']);
        $this->assertNotNull($cachedAgain);

        // Deleting actual post flushes cache AFTER deletion
        $this->assertTrue($this->postProxy->delete((string) $post->id));
        $this->assertNull($this->postProxy->findById($post->id, ['comments']));
    }

    public function test_gracefully_bypasses_tagged_caching_on_non_taggable_driver(): void
    {
        config()->set('cache.default', 'file');

        $post = Post::create(['title' => 'FileCache', 'status' => 'published', 'views' => 1]);

        $found = $this->postProxy->findById($post->id);
        $this->assertNotNull($found);
        $this->assertSame('FileCache', $found->title);

        $this->assertTrue($this->postProxy->delete((string) $post->id));
    }

    public function test_forwards_custom_methods_via_magic_call(): void
    {
        $this->assertSame('custom-ok', $this->postProxy->customHelper('ok'));
    }

    public function test_subclass_overriding_flush_cache_without_return_type_stays_compatible(): void
    {
        $customProxy = new class(new CachedPostRepository(new Post()), new Post()) extends ProxyRepository {
            public bool $flushed = false;

            public function flushCache()
            {
                $this->flushed = true;
                parent::flushCache();
            }
        };

        $customProxy->flushCache();
        $this->assertTrue($customProxy->flushed);
    }
}

class CachedPostRepository extends Repository implements ShouldCache
{
    public function customHelper(string $suffix): string
    {
        return 'custom-' . $suffix;
    }
}

class CachedCommentRepository extends Repository implements ShouldCache, RepositoryHasRelatedModels
{
    public function getRelatedModels(): array
    {
        return [Post::class];
    }
}
