# Areeyah Log Lens for Laravel

Advanced log navigation, filtering, and resolution management for Laravel applications.

## Features

- 🔍 **Filter logs by context** - Filter logs using custom context keys like user_id, request_id, etc.
- ✅ **Mark log entries as resolved** - Track which errors have been fixed
- 🧠 **Search log entries with multiple keywords** - AND/OR operators, quoted phrases support
- 📊 **Aggregation & Statistics** - Group similar logs, view trends
- 📤 **Export functionality** - Export to JSON, CSV, or NDJSON
- 🖥️ **Beautiful Web Interface** - Retro-terminal cyberpunk dashboard for visual log exploration
- 🔌 **Easy API integration** - RESTful API endpoints

## Installation

```bash
composer require areeyah/log-lens
```

Run migrations:

```bash
php artisan migrate
```

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=log-lens-config
```

Publish the web assets (for the UI):

```bash
php artisan vendor:publish --tag=log-lens-assets
```

### Queue Configuration (Recommended)

For optimal performance with bulk operations, configure a queue:

```bash
# In your .env file
LOG_LENS_QUEUE_CONNECTION=redis
LOG_LENS_QUEUE_QUEUE=log-lens
```

## Web Interface

Log Lens includes a stunning retro-terminal cyberpunk dashboard for visual log exploration.

### Accessing the Dashboard

Once installed, navigate to `/log-lens` (or your configured route prefix) in your browser.

### Features

- **Real-time Statistics** - Live counts of total, resolved, unresolved logs, and errors
- **Advanced Filtering** - Filter by log level, channel, resolution status
- **Smart Search** - Full-text search with AND/OR operators
- **Detail Panel** - Inspect individual log entries with context
- **Resolution Management** - Mark logs as resolved/unresolved with one click
- **Export** - Download logs as JSON, CSV, or NDJSON (streaming for large datasets)
- **Keyboard Shortcuts** - Press `Ctrl+R` to refresh, `Escape` to close details

### Customization

Configure the web interface in `config/log-lens.php`:

```php
'web' => [
    'enabled' => true,
    'route_prefix' => 'admin/log-lens',
    'middleware' => ['web', 'auth'],
],
```

## Usage

### Basic Querying

```php
use Areeyah\LogLens\Facades\LogLens;

// Get all error logs
$errors = LogLens::query()
    ->filterByLevel('error')
    ->get();

// Filter by context
$userLogs = LogLens::query()
    ->filterByContext('user_id', 123)
    ->get();

// Search with multiple keywords
$results = LogLens::query()
    ->search('database connection failed', 'AND')
    ->get();

// Complex filtering
$logs = LogLens::query()
    ->filterByLevel(['error', 'warning'])
    ->filterByChannel('app')
    ->filterByContext('request_id', 'abc-123')
    ->filterByResolutionStatus(false) // Only unresolved
    ->withContexts()
    ->withResolution()
    ->paginate(50);
```

### Marking Logs as Resolved

```php
$entry = LogEntry::where('uuid', 'some-uuid')->first();
$entry->markAsResolved(userId: auth()->id(), notes: 'Fixed in PR #123');

// Bulk resolve
LogLens::query()
    ->filterByLevel('error')
    ->filterByContext('exception_class', 'DatabaseException')
    ->resolve(resolver: auth()->id(), notes: 'Database failover resolved');
```

### Using the API

```bash
# List logs
curl /api/log-lens/logs

# Filter by level
curl "/api/log-lens/logs?level=error,warning"

# Search
curl -X POST /api/log-lens/search \
  -H "Content-Type: application/json" \
  -d '{"query": "database connection", "operator": "AND"}'

# Resolve a log
curl -X POST /api/log-lens/logs/{uuid}/resolve \
  -H "Content-Type: application/json" \
  -d '{"resolver": "admin@example.com", "notes": "Fixed"}'

# Bulk resolve (async with queue)
curl -X POST /api/log-lens/logs/bulk/resolve \
  -H "Content-Type: application/json" \
  -d '{"filter": {"level": ["error"]}, "async": true}'

# Export logs (streams large datasets)
curl -X POST /api/log-lens/export \
  -H "Content-Type: application/json" \
  -d '{"filter": {"level": ["error"]}, "format": "csv"}' \
  --output logs.csv
```

## Data Retention & Archival

Log Lens includes built-in commands for managing log data at scale:

### Archive Old Logs

Archive logs older than 30 days to S3 (or any configured disk):

```bash
php artisan log-lens:archive --days=30 --disk=s3
```

Options:
- `--days` - Archive logs older than this many days (default: 30)
- `--disk` - Storage disk to use (default: s3)
- `--batch` - Process records in batches (default: 1000)
- `--dry-run` - Preview what would be archived

### Purge Old Logs

Permanently delete old logs (use with caution):

```bash
php artisan log-lens:purge --days=90
```

Options:
- `--days` - Purge logs older than this many days (default: 90)
- `--batch` - Process records in batches (default: 1000)
- `--dry-run` - Preview what would be purged

### Schedule in Console Kernel

```php
// app/Console/Kernel.php
protected function schedule(Schedule $schedule): void
{
    // Archive logs daily at 2 AM
    $schedule->command('log-lens:archive --days=30')->dailyAt('02:00');
    
    // Purge archived logs weekly
    $schedule->command('log-lens:purge --days=90')->weekly();
}
```

## Rate Limiting

API endpoints are protected by rate limiting:

| Endpoint | Limit |
|----------|-------|
| General API | 60/minute |
| Search | 30/minute |
| Export | 10/minute |
| Bulk Operations | 5/minute |

Configure in `config/log-lens.php`:

```php
'rate_limits' => [
    'default' => 60,
    'search' => 30,
    'export' => 10,
    'bulk' => 5,
],
```

## Caching

Log Lens caches frequently accessed data:

- **Statistics** - 60 second TTL
- **Aggregations** - 5 minute TTL
- **Individual Logs** - 60 second TTL

Configure in `config/log-lens.php`:

```php
'cache' => [
    'enabled' => true,
    'store' => 'redis',
    'ttl' => 300,
],
```

## Testing

```bash
composer test
composer test-coverage
```

## License

MIT
