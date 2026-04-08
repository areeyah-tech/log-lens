<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Tests\Unit\Services;

use Areeyah\LogLens\Models\LogEntry;
use Areeyah\LogLens\Services\LogQueryService;
use Areeyah\LogLens\Tests\TestCase;

class LogQueryServiceTest extends TestCase
{
    private LogQueryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LogQueryService();
    }

    /** @test */
    public function it_can_filter_by_single_level(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);

        $results = $this->service->filterByLevel('error')->get();

        $this->assertCount(1, $results);
        $this->assertEquals('2', $results->first()->uuid);
    }

    /** @test */
    public function it_can_filter_by_multiple_levels(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);
        LogEntry::create(['uuid' => '3', 'level' => 3, 'level_name' => 'warning', 'channel' => 'app', 'message' => 'Warning']);

        $results = $this->service->filterByLevel(['error', 'warning'])->get();

        $this->assertCount(2, $results);
    }

    /** @test */
    public function it_can_filter_by_channel(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'App log']);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'queue', 'message' => 'Queue log']);

        $results = $this->service->filterByChannel('queue')->get();

        $this->assertCount(1, $results);
        $this->assertEquals('queue', $results->first()->channel);
    }

    /** @test */
    public function it_can_filter_by_context(): void
    {
        $entry1 = LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);
        $entry1->contexts()->create(['key' => 'user_id', 'value' => 123]);

        $entry2 = LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);
        $entry2->contexts()->create(['key' => 'user_id', 'value' => 456]);

        $results = $this->service->filterByContext('user_id', 123)->get();

        $this->assertCount(1, $results);
        $this->assertEquals('1', $results->first()->uuid);
    }

    /** @test */
    public function it_can_filter_by_multiple_contexts(): void
    {
        $entry = LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);
        $entry->contexts()->create(['key' => 'user_id', 'value' => 123]);
        $entry->contexts()->create(['key' => 'action', 'value' => 'login']);

        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);

        $results = $this->service->filterByContexts(['user_id' => 123, 'action' => 'login'])->get();

        $this->assertCount(1, $results);
    }

    /** @test */
    public function it_can_filter_by_date_range(): void
    {
        $now = now();
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Old', 'created_at' => $now->copy()->subDays(5)]);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Recent', 'created_at' => $now->copy()->subDay()]);
        LogEntry::create(['uuid' => '3', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Today', 'created_at' => $now]);

        $results = $this->service->resetQuery()
            ->filterByDateRange(from: $now->copy()->subDays(2)->toDateTimeString())
            ->get();

        $this->assertCount(2, $results);
    }

    /** @test */
    public function it_can_filter_by_relative_time(): void
    {
        $now = now();
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Old', 'created_at' => $now->copy()->subHours(25)]);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Recent', 'created_at' => $now->copy()->subHour()]);

        $results = $this->service->resetQuery()->filterByRelativeTime($now->copy()->subHours(24)->toDateTimeString())->get();

        $this->assertCount(1, $results);
        $this->assertEquals('2', $results->first()->uuid);
    }

    /** @test */
    public function it_can_filter_by_resolution_status(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Resolved', 'resolved_at' => now()]);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Unresolved']);

        $resolved = $this->service->resetQuery()->filterByResolutionStatus(true)->get();
        $unresolved = $this->service->resetQuery()->filterByResolutionStatus(false)->get();

        $this->assertCount(1, $resolved);
        $this->assertCount(1, $unresolved);
    }

    /** @test */
    public function it_can_search_log_messages(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Database connection established']);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Cache cleared successfully']);

        $results = $this->service->search('database', 'AND')->get();

        $this->assertCount(1, $results);
        $this->assertStringContainsString('Database', $results->first()->message);
    }

    /** @test */
    public function it_can_apply_multiple_filters_chained(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'App error']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'queue', 'message' => 'Queue error']);
        LogEntry::create(['uuid' => '3', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'App info']);

        $results = $this->service
            ->filterByLevel('error')
            ->filterByChannel('app')
            ->get();

        $this->assertCount(1, $results);
        $this->assertEquals('1', $results->first()->uuid);
    }

    /** @test */
    public function it_can_sort_results(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'First', 'created_at' => now()->subMinutes(2)]);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Second', 'created_at' => now()->subMinute()]);
        LogEntry::create(['uuid' => '3', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Third', 'created_at' => now()]);

        $results = $this->service->sortBy('created_at', 'asc')->get();

        $this->assertEquals('1', $results->first()->uuid);
        $this->assertEquals('3', $results->last()->uuid);
    }

    /** @test */
    public function it_can_paginate_results(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            LogEntry::create(['uuid' => (string) $i, 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => "Log $i"]);
        }

        $pagination = $this->service->paginate(10);

        $this->assertCount(10, $pagination->items());
        $this->assertEquals(15, $pagination->total());
        $this->assertEquals(2, $pagination->lastPage());
    }

    /** @test */
    public function it_tracks_applied_filters(): void
    {
        $this->service
            ->filterByLevel('error')
            ->filterByChannel('app')
            ->filterByContext('user_id', 123);

        $filters = $this->service->getFilters();

        $this->assertArrayHasKey('level', $filters);
        $this->assertArrayHasKey('channel', $filters);
        $this->assertArrayHasKey('context:user_id', $filters);
    }

    /** @test */
    public function it_can_count_results(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);

        $count = $this->service->count();

        $this->assertEquals(2, $count);
    }

    /** @test */
    public function it_can_eager_load_contexts(): void
    {
        $entry = LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);
        $entry->contexts()->create(['key' => 'user_id', 'value' => json_encode(123)]);

        $result = $this->service->withContexts()->first();

        $this->assertTrue($result->relationLoaded('contexts'));
    }

    /** @test */
    public function it_can_eager_load_resolution(): void
    {
        $entry = LogEntry::create(['uuid' => '1', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);
        $entry->markAsResolved();

        $result = $this->service->withResolution()->first();

        $this->assertTrue($result->relationLoaded('resolution'));
    }
}
