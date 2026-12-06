<?php

namespace Soukar\Larepo\Tests\Feature;

use Soukar\Larepo\Repositories\Repository;
use Soukar\Larepo\Services\DataLimitService;
use Soukar\Larepo\Tests\Fixtures\Comment;
use Soukar\Larepo\Tests\Fixtures\CustomKeyItem;
use Soukar\Larepo\Tests\Fixtures\Post;
use Soukar\Larepo\Tests\TestCase;

class RepositoryTest extends TestCase
{
    private Repository $postRepo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();
        $this->postRepo = new Repository(new Post());
    }

    public function test_get_where_supports_scopes_where_doesnt_have_and_order_by_styles(): void
    {
        $p1 = Post::create(['title' => 'Alpha', 'status' => 'published', 'views' => 100]);
        $p2 = Post::create(['title' => 'Beta', 'status' => 'published', 'views' => 50]);
        $p3 = Post::create(['title' => 'Gamma', 'status' => 'draft', 'views' => 200]);

        Comment::create(['post_id' => $p1->id, 'body' => 'Nice', 'approved' => true]);

        // whereDoesNotHaveRelations (previously unimplemented!)
        $withoutComments = $this->postRepo->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            whereDoesNotHaveRelations: ['comments']
        );
        $this->assertEqualsCanonicalizing([$p2->id, $p3->id], $withoutComments->pluck('id')->all());

        // Scopes passed through getWhere() (indexed, single value, array args, legacy empty array)
        $publishedOnly = $this->postRepo->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            scopes: ['published']
        );
        $this->assertEqualsCanonicalizing([$p1->id, $p2->id], $publishedOnly->pluck('id')->all());

        $byStatus = $this->postRepo->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            scopes: ['withStatus' => 'draft']
        );
        $this->assertSame([$p3->id], $byStatus->pluck('id')->all());

        $minViewsPublished = $this->postRepo->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            scopes: ['minViews' => [80, 'published']]
        );
        $this->assertSame([$p1->id], $minViewsPublished->pluck('id')->all());

        $legacyScope = $this->postRepo->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            scopes: ['published' => []]
        );
        $this->assertCount(2, $legacyScope);

        // orderBy associative syntax & tuple syntax
        $orderedAssoc = $this->postRepo->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            orderBy: ['views' => 'desc']
        );
        $this->assertSame([$p3->id, $p1->id, $p2->id], $orderedAssoc->pluck('id')->all());

        $orderedTuple = $this->postRepo->getWhere(
            dataLimit: new DataLimitService(DataLimitService::ALL),
            orderBy: [['views', 'asc']]
        );
        $this->assertSame([$p2->id, $p1->id, $p3->id], $orderedTuple->pluck('id')->all());
    }

    public function test_repository_query_service_handles_complex_filters_safely(): void
    {
        Post::create(['title' => 'A', 'status' => 'published', 'views' => 10]);
        Post::create(['title' => 'B', 'status' => 'draft', 'views' => 50]);
        Post::create(['title' => 'C', 'status' => 'archived', 'views' => 100]);

        $results = $this->postRepo->getWhere(
            whereFilters: [
                [],
                ['views', '>=', 10],
                'andGroup' => [
                    ['status' => 'published'],
                    ['or' => ['views', '>=', 100]],
                ],
            ],
            dataLimit: new DataLimitService(DataLimitService::ALL),
            orderBy: ['title' => 'asc']
        );

        $this->assertSame(['A', 'C'], $results->pluck('title')->all());

        $closureResults = $this->postRepo->getWhere(
            whereFilters: [
                fn ($q) => $q->where('title', 'B'),
            ],
            dataLimit: new DataLimitService(DataLimitService::ALL)
        );
        $this->assertSame(['B'], $closureResults->pluck('title')->all());
    }

    public function test_find_where_is_implemented_directly_on_repository(): void
    {
        $post = Post::create(['title' => 'FindMe', 'status' => 'published', 'views' => 5]);
        Comment::create(['post_id' => $post->id, 'body' => 'Hello', 'approved' => true]);

        $found = $this->postRepo->findWhere(['title' => 'FindMe'], ['comments']);

        $this->assertNotNull($found);
        $this->assertSame($post->id, $found->id);
        $this->assertTrue($found->relationLoaded('comments'));
        $this->assertCount(1, $found->comments);
    }

    public function test_update_works_with_custom_primary_key_and_delete_handles_missing_records(): void
    {
        $customRepo = new Repository(new CustomKeyItem());
        $customRepo->add(['code' => 'SKU-100', 'name' => 'Initial']);

        $updated = $customRepo->update(['name' => 'Updated'], 'SKU-100');
        $this->assertTrue($updated);
        $this->assertSame('Updated', $customRepo->findById('SKU-100')->name);

        // Deleting nonexistent ID returns false instead of throwing on null
        $this->assertFalse($this->postRepo->delete('999999'));

        // Deleting with relationsToDelete removes both relations and parent atomically
        $post = Post::create(['title' => 'DeleteMe', 'status' => 'draft', 'views' => 0]);
        Comment::create(['post_id' => $post->id, 'body' => 'Child', 'approved' => false]);

        $this->assertTrue($this->postRepo->delete((string) $post->id, ['comments']));
        $this->assertSame(0, Post::count());
        $this->assertSame(0, Comment::count());
    }
}
