<?php

declare(strict_types=1);

namespace Areeyah\LogLens\Tests\Unit\Models;

use Areeyah\LogLens\Models\LogEntry;
use Areeyah\LogLens\Models\LogContext;
use Areeyah\LogLens\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class LogEntryTest extends TestCase
{
    /** @test */
    public function it_can_create_a_log_entry(): void
    {
        $entry = LogEntry::create([
            'uuid' => 'test-uuid-123',
            'channel' => 'app',
            'level' => 4,
            'level_name' => 'error',
            'message' => 'Test error message',
        ]);

        $this->assertDatabaseHas('log_entries', [
            'uuid' => 'test-uuid-123',
            'message' => 'Test error message',
        ]);
        $this->assertEquals('error', $entry->level_name);
    }

    /** @test */
    public function it_can_filter_by_level(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);
        LogEntry::create(['uuid' => '3', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Another Error']);

        $errors = LogEntry::level('error')->get();

        $this->assertCount(2, $errors);
        $this->assertTrue($errors->every(fn($e) => $e->level === 4));
    }

    /** @test */
    public function it_can_filter_by_multiple_levels(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Info']);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Error']);
        LogEntry::create(['uuid' => '3', 'level' => 3, 'level_name' => 'warning', 'channel' => 'app', 'message' => 'Warning']);

        $results = LogEntry::level(['error', 'warning'])->get();

        $this->assertCount(2, $results);
    }

    /** @test */
    public function it_can_filter_by_context(): void
    {
        $entry = LogEntry::create([
            'uuid' => '1',
            'level' => 1,
            'level_name' => 'info',
            'channel' => 'app',
            'message' => 'Test',
        ]);
        $entry->contexts()->create(['key' => 'user_id', 'value' => 123]);

        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'Other']);

        $results = LogEntry::withContext('user_id', 123)->get();

        $this->assertCount(1, $results);
        $this->assertEquals('1', $results->first()->uuid);
    }

    /** @test */
    public function it_can_mark_entry_as_resolved(): void
    {
        $entry = LogEntry::create([
            'uuid' => '1',
            'level' => 4,
            'level_name' => 'error',
            'channel' => 'app',
            'message' => 'Test error',
        ]);

        $this->assertFalse($entry->isResolved());

        $entry->markAsResolved(userId: 1, notes: 'Fixed the issue');

        $this->assertTrue($entry->fresh()->isResolved());
        $this->assertEquals(1, $entry->fresh()->resolved_by);
        $this->assertDatabaseHas('log_resolutions', [
            'log_entry_id' => $entry->id,
            'resolution_notes' => 'Fixed the issue',
        ]);
    }

    /** @test */
    public function it_can_unresolve_an_entry(): void
    {
        $entry = LogEntry::create([
            'uuid' => '1',
            'level' => 4,
            'level_name' => 'error',
            'channel' => 'app',
            'message' => 'Test error',
            'resolved_at' => now(),
            'resolved_by' => 1,
        ]);

        $entry->markAsUnresolved();

        $this->assertFalse($entry->fresh()->isResolved());
        $this->assertNull($entry->fresh()->resolved_at);
    }

    /** @test */
    public function it_can_scope_resolved_entries(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Test', 'resolved_at' => now()]);
        LogEntry::create(['uuid' => '2', 'level' => 4, 'level_name' => 'error', 'channel' => 'app', 'message' => 'Test']);

        $resolved = LogEntry::resolved()->get();
        $unresolved = LogEntry::unresolved()->get();

        $this->assertCount(1, $resolved);
        $this->assertCount(1, $unresolved);
    }

    /** @test */
    public function it_has_many_contexts(): void
    {
        $entry = LogEntry::create([
            'uuid' => '1',
            'level' => 1,
            'level_name' => 'info',
            'channel' => 'app',
            'message' => 'Test',
        ]);

        $entry->contexts()->create(['key' => 'user_id', 'value' => 123]);
        $entry->contexts()->create(['key' => 'request_id', 'value' => json_encode('abc-123')]);

        $this->assertCount(2, $entry->contexts);
        $this->assertTrue($entry->contexts->contains('key', 'user_id'));
    }

    /** @test */
    public function it_has_resolution_relationship(): void
    {
        $entry = LogEntry::create([
            'uuid' => '1',
            'level' => 4,
            'level_name' => 'error',
            'channel' => 'app',
            'message' => 'Test',
        ]);
        $entry->markAsResolved(userId: 1);

        $this->assertNotNull($entry->resolution);
        $this->assertEquals(1, $entry->resolution->user_id);
    }

    /** @test */
    public function it_can_search_with_and_operator(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'database connection failed']);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'database query executed']);
        LogEntry::create(['uuid' => '3', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'cache connection failed']);

        $results = LogEntry::search('database connection', 'AND')->get();

        $this->assertCount(1, $results);
        $this->assertEquals('1', $results->first()->uuid);
    }

    /** @test */
    public function it_can_search_with_or_operator(): void
    {
        LogEntry::create(['uuid' => '1', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'database connection failed']);
        LogEntry::create(['uuid' => '2', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'cache cleared']);
        LogEntry::create(['uuid' => '3', 'level' => 1, 'level_name' => 'info', 'channel' => 'app', 'message' => 'user logged in']);

        $results = LogEntry::search('database cache', 'OR')->get();

        $this->assertCount(2, $results);
    }

    /** @test */
    public function it_can_parse_search_terms_with_quotes(): void
    {
        $entry = new LogEntry();
        $method = new \ReflectionMethod($entry, 'parseSearchTerms');
        $method->setAccessible(true);

        $terms = $method->invoke($entry, '"database connection" error');

        $this->assertEquals(['database connection', 'error'], $terms);
    }

    /** @test */
    public function it_converts_level_string_to_integer(): void
    {
        $entry = new LogEntry();
        $method = new \ReflectionMethod($entry, 'levelToInt');
        $method->setAccessible(true);

        $this->assertEquals(4, $method->invoke($entry, 'error'));
        $this->assertEquals(1, $method->invoke($entry, 'info'));
        $this->assertEquals(0, $method->invoke($entry, 'unknown'));
    }
}
