<?php

namespace Soukar\Larepo\Tests\Unit;

use InvalidArgumentException;
use Soukar\Larepo\Services\DataLimitService;
use Soukar\Larepo\Tests\Fixtures\Post;
use Soukar\Larepo\Tests\TestCase;

class DataLimitServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDatabase();
    }

    public function test_cache_suffix_methods_are_consistent_and_distinct(): void
    {
        $page1 = new DataLimitService(DataLimitService::PAGINATION, 'page', 10, 1);
        $page2 = new DataLimitService(DataLimitService::PAGINATION, 'page', 10, 2);
        $all = new DataLimitService(DataLimitService::ALL);
        $take5 = new DataLimitService(DataLimitService::TAKE, takeItemsCount: 5);
        $take10 = new DataLimitService(DataLimitService::TAKE, takeItemsCount: 10);

        $this->assertSame($page1->getCacheSuffix(), $page1->getCaheSuffix());
        $this->assertNotSame($page1->getCacheSuffix(), $page2->getCacheSuffix());
        $this->assertNotSame($page1->getCacheSuffix(), $all->getCacheSuffix());
        $this->assertNotSame($take5->getCacheSuffix(), $take10->getCacheSuffix());
    }

    public function test_invalid_limit_type_throws_exception(): void
    {
        $service = new DataLimitService('invalid_mode');

        $this->expectException(InvalidArgumentException::class);
        $service->getCacheSuffix();
    }

    public function test_get_handles_all_take_and_pagination_modes(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            Post::create(['title' => "Post {$i}", 'status' => 'published', 'views' => $i]);
        }

        $all = (new DataLimitService(DataLimitService::ALL))->get(Post::query());
        $this->assertCount(5, $all);

        $take = (new DataLimitService(DataLimitService::TAKE, takeItemsCount: 2))->get(Post::query());
        $this->assertCount(2, $take);

        $paginated = (new DataLimitService(DataLimitService::PAGINATION, paginationPageItemsCount: 2, paginationPage: 2))->get(Post::query());
        $this->assertSame(2, $paginated->currentPage());
        $this->assertSame(5, $paginated->total());
        $this->assertCount(2, $paginated->items());
    }

    public function test_falls_back_safely_when_config_keys_are_null(): void
    {
        config()->set('larepo.data_limit.pagination.pageName', null);
        config()->set('larepo.data_limit.pagination.itemsCount', null);
        config()->set('larepo.data_limit.take.itemsCount', null);

        $service = new DataLimitService(DataLimitService::PAGINATION);
        $result = $service->get(Post::query());

        $this->assertSame(10, $result->perPage());
        $this->assertSame('page', $result->getPageName());
    }
}
