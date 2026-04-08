<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Tests\Feature\Api;

use Areeyah\LogLens\Models\LogEntry;
use Areeyah\LogLens\Tests\TestCase;

class LogControllerTest extends TestCase
{
    /** @test */
    public function it_can_list_logs_via_api(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);

        $response = $this->getJson('/api/log-lens/logs');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['uuid', 'level', 'level_name', 'message', 'channel']
                ]
            ]);
    }

    /** @test */
    public function it_can_filter_logs_by_level_via_api(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);

        $response = $this->getJson('/api/log-lens/logs?level=error');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.level_name', 'error');
    }

    /** @test */
    public function it_can_filter_logs_by_multiple_levels_via_api(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);
        LogEntry::create(['uuid' => '3', 'level' => 3, 'level_name' => 'warning', 'channel' => 'app', 'message' => 'Warning']);

        $response = $this->getJson('/api/log-lens/logs?level=error,warning');

        $response->assertOk()
            ->assertJsonCount(2, 'data');
    }

    /** @test */
    public function it_can_get_single_log_by_uuid(): void
    {
        LogEntry::create(['uuid' => 'test-uuid', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);

        $response = $this->getJson('/api/log-lens/logs/test-uuid');

        $response->assertOk()
            ->assertJsonPath('uuid', 'test-uuid');
    }

    /** @test */
    public function it_returns_404_for_nonexistent_log(): void
    {
        $response = $this->getJson('/api/log-lens/logs/nonexistent');

        $response->assertNotFound()
            ->assertJson(['error' => 'Log entry not found']);
    }

    /** @test */
    public function it_can_search_logs_via_api(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Database connection']);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Cache cleared']);

        $response = $this->postJson('/api/log-lens/search', [
            'query' => 'database',
            'operator' => 'AND'
        ]);

        $response->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function it_can_resolve_log_via_api(): void
    {
        $entry = LogEntry::create(['uuid' => '1', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);

        $response = $this->postJson('/api/log-lens/logs/1/resolve', [
            'resolver' => 'admin@example.com',
            'notes' => 'Fixed in commit abc123'
        ]);

        $response->assertOk();
        $this->assertTrue($entry->fresh()->isResolved());
    }

    /** @test */
    public function it_can_unresolve_log_via_api(): void
    {
        $entry = LogEntry::create([
            'uuid' => '1',
            'level' => 4,
            'level_name' => 'error',
            'channel' => 'app',
            'message' => 'Error',
            'resolved_at' => now(),
            'resolved_by' => 1
        ]);

        $response = $this->postJson('/api/log-lens/logs/1/unresolve');

        $response->assertOk();
        $this->assertFalse($entry->fresh()->isResolved());
    }

    /** @test */
    public function it_can_bulk_resolve_logs_via_api(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error 1']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error 2']);
        LogEntry::create(['uuid' => '3', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);

        // Test synchronous mode with async=false
        $response = $this->postJson('/api/log-lens/logs/bulk/resolve', [
            'filter' => ['level' => ['error']],
            'resolver' => 'admin@example.com',
            'notes' => 'Bulk resolution',
            'async' => false,
        ]);

        $response->assertOk()
            ->assertJson(['resolved' => 2]);

        $this->assertEquals(2, LogEntry::resolved()->count());
    }

    /** @test */
    public function it_can_queue_bulk_resolve_job(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error 1']);

        $response = $this->postJson('/api/log-lens/logs/bulk/resolve', [
            'filter' => ['level' => ['error']],
            'resolver' => 'admin@example.com',
            'notes' => 'Bulk resolution',
            'async' => true,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'status'])
            ->assertJson(['status' => 'queued']);
    }

    /** @test */
    public function it_can_get_aggregation_by_level(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error 1']);
        LogEntry::create(['uuid' => '3', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error 2']);

        $response = $this->getJson('/api/log-lens/aggregate/level');

        $response->assertOk()
            ->assertJsonCount(2);
    }

    /** @test */
    public function it_can_get_context_values(): void
    {
        $entry = LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);
        $entry->contexts()->create(['key' => 'user_id', 'value' => 123]);
        $entry->contexts()->create(['key' => 'user_id', 'value' => 456]);

        $response = $this->getJson('/api/log-lens/contexts/user_id/values');

        $response->assertOk()
            ->assertJsonStructure(['key', 'values']);
    }

    /** @test */
    public function it_can_get_summary_stats(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);

        $response = $this->getJson('/api/log-lens/stats/summary');

        $response->assertOk()
            ->assertJsonStructure(['total', 'byLevel', 'byChannel', 'resolved', 'unresolved']);
    }

    /** @test */
    public function it_can_export_logs(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Test']);

        $response = $this->postJson('/api/log-lens/export', [
            'filter' => [],
            'format' => 'json'
        ]);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('Content-Disposition');
    }

    /** @test */
    public function it_validates_export_format(): void
    {
        $response = $this->postJson('/api/log-lens/export', [
            'filter' => [],
            'format' => 'invalid'
        ]);

        $response->assertStatus(422);
    }
}
