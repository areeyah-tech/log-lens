<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Lens // System Monitor</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            /* Core Palette - Amber/Cyan Cyberpunk */
            --bg-primary: #0a0a0b;
            --bg-secondary: #111114;
            --bg-tertiary: #1a1a1f;
            --bg-hover: #25252c;
            
            /* Neon Accents */
            --amber: #ffb000;
            --amber-dim: #b87d00;
            --amber-glow: rgba(255, 176, 0, 0.4);
            --cyan: #00d9ff;
            --cyan-dim: #0099b3;
            --cyan-glow: rgba(0, 217, 255, 0.4);
            --magenta: #ff2a6d;
            --magenta-dim: #b31d4c;
            --green: #39ff14;
            --green-dim: #28b30e;
            --red: #ff3c38;
            --red-dim: #b32926;
            
            /* Semantic Colors */
            --text-primary: #e8e8ea;
            --text-secondary: #8b8b91;
            --text-muted: #5a5a60;
            --border-color: #2a2a30;
            
            /* Log Level Colors */
            --level-debug: #6c6c7a;
            --level-info: var(--cyan);
            --level-notice: var(--cyan-dim);
            --level-warning: var(--amber);
            --level-error: var(--red);
            --level-critical: var(--magenta);
            --level-alert: #ff6b35;
            --level-emergency: #ff003c;
            
            /* Typography */
            --font-display: 'Chakra Petch', sans-serif;
            --font-mono: 'JetBrains Mono', 'IBM Plex Mono', monospace;
            
            /* Spacing */
            --sidebar-width: 280px;
            --header-height: 64px;
            --detail-width: 480px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            height: 100%;
            overflow: hidden;
        }

        body {
            font-family: var(--font-mono);
            background: var(--bg-primary);
            color: var(--text-primary);
            font-size: 13px;
            line-height: 1.6;
        }

        /* CRT Scanline Effect */
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: repeating-linear-gradient(
                0deg,
                rgba(0, 0, 0, 0.15) 0px,
                rgba(0, 0, 0, 0.15) 1px,
                transparent 1px,
                transparent 2px
            );
            pointer-events: none;
            z-index: 9999;
            opacity: 0.5;
        }

        /* Subtle vignette */
        body::after {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(
                ellipse at center,
                transparent 0%,
                rgba(0, 0, 0, 0.4) 100%
            );
            pointer-events: none;
            z-index: 9998;
        }

        /* Animations */
        @keyframes glow-pulse {
            0%, 100% { box-shadow: 0 0 5px var(--amber-glow), 0 0 10px var(--amber-glow); }
            50% { box-shadow: 0 0 10px var(--amber-glow), 0 0 20px var(--amber-glow), 0 0 30px var(--amber-glow); }
        }

        @keyframes text-flicker {
            0%, 100% { opacity: 1; }
            41% { opacity: 1; }
            42% { opacity: 0.8; }
            43% { opacity: 1; }
            47% { opacity: 1; }
            48% { opacity: 0.3; }
            49% { opacity: 1; }
        }

        @keyframes slide-in {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes fade-in {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes pulse-border {
            0%, 100% { border-color: var(--border-color); }
            50% { border-color: var(--amber-dim); }
        }

        @keyframes data-stream {
            0% { background-position: 0% 0%; }
            100% { background-position: 0% 100%; }
        }

        /* Layout */
        .app-container {
            display: grid;
            grid-template-columns: var(--sidebar-width) 1fr;
            grid-template-rows: var(--header-height) 1fr;
            height: 100vh;
            position: relative;
            z-index: 1;
        }

        /* Header */
        .header {
            grid-column: 1 / -1;
            background: var(--bg-secondary);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 24px;
            position: relative;
        }

        .header::after {
            content: '';
            position: absolute;
            bottom: -1px;
            left: 0;
            width: 100%;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--amber), transparent);
            opacity: 0.5;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .brand-icon {
            width: 32px;
            height: 32px;
            border: 2px solid var(--amber);
            border-radius: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .brand-icon::before {
            content: '';
            width: 16px;
            height: 16px;
            background: var(--amber);
            clip-path: polygon(50% 0%, 100% 50%, 50% 100%, 0% 50%);
        }

        .brand-text {
            font-family: var(--font-display);
            font-size: 18px;
            font-weight: 600;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: var(--amber);
            text-shadow: 0 0 10px var(--amber-glow);
        }

        .brand-sub {
            font-size: 10px;
            color: var(--text-muted);
            letter-spacing: 4px;
            margin-top: -4px;
        }

        .header-stats {
            display: flex;
            gap: 32px;
        }

        .stat-item {
            text-align: center;
        }

        .stat-value {
            font-family: var(--font-display);
            font-size: 20px;
            font-weight: 600;
            color: var(--cyan);
            text-shadow: 0 0 10px var(--cyan-glow);
            animation: text-flicker 4s infinite;
        }

        .stat-value.warning { color: var(--amber); text-shadow: 0 0 10px var(--amber-glow); }
        .stat-value.danger { color: var(--red); text-shadow: 0 0 10px rgba(255, 60, 56, 0.4); }
        .stat-value.success { color: var(--green); text-shadow: 0 0 10px rgba(57, 255, 20, 0.4); }

        .stat-label {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--text-muted);
        }

        .header-actions {
            display: flex;
            gap: 12px;
        }

        /* Buttons */
        .btn {
            font-family: var(--font-mono);
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 8px 16px;
            background: var(--bg-tertiary);
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn:hover {
            border-color: var(--amber);
            color: var(--amber);
            box-shadow: 0 0 10px var(--amber-glow);
        }

        .btn-primary {
            background: var(--amber);
            border-color: var(--amber);
            color: var(--bg-primary);
            font-weight: 600;
        }

        .btn-primary:hover {
            background: transparent;
            color: var(--amber);
        }

        .btn-icon {
            width: 36px;
            height: 36px;
            padding: 0;
            justify-content: center;
        }

        /* Sidebar */
        .sidebar {
            background: var(--bg-secondary);
            border-right: 1px solid var(--border-color);
            padding: 20px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .sidebar-section {
            animation: slide-in 0.3s ease forwards;
        }

        .sidebar-title {
            font-family: var(--font-display);
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: var(--amber);
            margin-bottom: 12px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border-color);
        }

        /* Search Box */
        .search-box {
            position: relative;
        }

        .search-input {
            width: 100%;
            font-family: var(--font-mono);
            font-size: 12px;
            padding: 10px 36px 10px 12px;
            background: var(--bg-tertiary);
            border: 1px solid var(--border-color);
            color: var(--text-primary);
            outline: none;
            transition: all 0.2s ease;
        }

        .search-input:focus {
            border-color: var(--cyan);
            box-shadow: 0 0 10px var(--cyan-glow);
        }

        .search-input::placeholder {
            color: var(--text-muted);
        }

        .search-icon {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
        }

        /* Filter Groups */
        .filter-group {
            margin-bottom: 16px;
        }

        .filter-label {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--text-secondary);
            margin-bottom: 8px;
            display: block;
        }

        .filter-options {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .filter-chip {
            font-size: 10px;
            padding: 4px 10px;
            background: var(--bg-tertiary);
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
            cursor: pointer;
            transition: all 0.15s ease;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .filter-chip:hover {
            border-color: var(--cyan);
            color: var(--cyan);
        }

        .filter-chip.active {
            background: var(--cyan);
            border-color: var(--cyan);
            color: var(--bg-primary);
            font-weight: 600;
        }

        .filter-chip.level-debug.active { background: var(--level-debug); border-color: var(--level-debug); }
        .filter-chip.level-info.active { background: var(--level-info); border-color: var(--level-info); }
        .filter-chip.level-warning.active { background: var(--level-warning); border-color: var(--level-warning); color: var(--bg-primary); }
        .filter-chip.level-error.active { background: var(--level-error); border-color: var(--level-error); }
        .filter-chip.level-critical.active { background: var(--level-critical); border-color: var(--level-critical); }
        .filter-chip.level-emergency.active { background: var(--level-emergency); border-color: var(--level-emergency); }

        /* Main Content */
        .main {
            display: grid;
            grid-template-columns: 1fr auto;
            overflow: hidden;
            background: var(--bg-primary);
        }

        /* Log List */
        .log-list-container {
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .log-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 20px;
            border-bottom: 1px solid var(--border-color);
            background: var(--bg-secondary);
        }

        .toolbar-info {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .results-count {
            font-size: 11px;
            color: var(--text-secondary);
        }

        .results-count strong {
            color: var(--cyan);
            font-weight: 600;
        }

        .pagination {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .page-btn {
            min-width: 28px;
            height: 28px;
            padding: 0 8px;
            font-family: var(--font-mono);
            font-size: 11px;
            background: var(--bg-tertiary);
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .page-btn:hover:not(:disabled) {
            border-color: var(--cyan);
            color: var(--cyan);
        }

        .page-btn.active {
            background: var(--cyan);
            border-color: var(--cyan);
            color: var(--bg-primary);
            font-weight: 600;
        }

        .page-btn:disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }

        .log-list {
            flex: 1;
            overflow-y: auto;
            padding: 8px;
        }

        /* Log Entry */
        .log-entry {
            display: grid;
            grid-template-columns: 60px 140px 1fr 100px 36px;
            align-items: center;
            gap: 12px;
            padding: 10px 16px;
            margin-bottom: 4px;
            background: var(--bg-secondary);
            border: 1px solid transparent;
            border-left: 3px solid transparent;
            cursor: pointer;
            transition: all 0.15s ease;
            animation: fade-in 0.2s ease forwards;
        }

        .log-entry:hover {
            background: var(--bg-hover);
            border-color: var(--border-color);
        }

        .log-entry.selected {
            background: var(--bg-tertiary);
            border-color: var(--cyan);
            border-left-color: var(--cyan);
            box-shadow: 0 0 15px rgba(0, 217, 255, 0.1);
        }

        .log-entry.resolved {
            opacity: 0.6;
        }

        .log-entry.resolved .log-message {
            text-decoration: line-through;
            color: var(--text-muted);
        }

        .log-level {
            font-family: var(--font-display);
            font-size: 9px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            padding: 3px 8px;
            border-radius: 2px;
            text-align: center;
        }

        .log-level.debug { background: rgba(108, 108, 122, 0.2); color: var(--level-debug); }
        .log-level.info { background: rgba(0, 217, 255, 0.1); color: var(--level-info); text-shadow: 0 0 5px var(--cyan-glow); }
        .log-level.notice { background: rgba(0, 153, 179, 0.1); color: var(--level-notice); }
        .log-level.warning { background: rgba(255, 176, 0, 0.1); color: var(--level-warning); }
        .log-level.error { background: rgba(255, 60, 56, 0.1); color: var(--level-error); }
        .log-level.critical { background: rgba(255, 42, 109, 0.1); color: var(--level-critical); }
        .log-level.alert { background: rgba(255, 107, 53, 0.1); color: var(--level-alert); }
        .log-level.emergency { background: rgba(255, 0, 60, 0.15); color: var(--level-emergency); animation: text-flicker 2s infinite; }

        .log-time {
            font-size: 11px;
            color: var(--text-secondary);
            font-family: var(--font-mono);
        }

        .log-message {
            font-size: 12px;
            color: var(--text-primary);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .log-channel {
            font-size: 10px;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-align: right;
        }

        .log-status {
            display: flex;
            justify-content: center;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--text-muted);
        }

        .status-dot.resolved { background: var(--green); box-shadow: 0 0 8px var(--green); }
        .status-dot.unresolved { background: var(--magenta); box-shadow: 0 0 8px var(--magenta); }

        /* Detail Panel */
        .detail-panel {
            width: var(--detail-width);
            background: var(--bg-secondary);
            border-left: 1px solid var(--border-color);
            display: flex;
            flex-direction: column;
            transform: translateX(100%);
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .detail-panel.open {
            transform: translateX(0);
        }

        .detail-header {
            padding: 20px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
        }

        .detail-title {
            font-family: var(--font-display);
            font-size: 14px;
            font-weight: 600;
            color: var(--amber);
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .detail-subtitle {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 4px;
        }

        .detail-close {
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            padding: 4px;
            font-size: 18px;
            line-height: 1;
            transition: color 0.2s ease;
        }

        .detail-close:hover {
            color: var(--red);
        }

        .detail-content {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
        }

        .detail-section {
            margin-bottom: 24px;
        }

        .detail-section-title {
            font-family: var(--font-display);
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: var(--cyan);
            margin-bottom: 12px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border-color);
        }

        .detail-field {
            margin-bottom: 16px;
        }

        .detail-field-label {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: var(--text-muted);
            margin-bottom: 4px;
        }

        .detail-field-value {
            font-size: 12px;
            color: var(--text-primary);
            word-break: break-word;
        }

        .detail-field-value.code {
            font-family: var(--font-mono);
            background: var(--bg-tertiary);
            padding: 12px;
            border-left: 3px solid var(--amber);
        }

        .context-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .context-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 12px;
            background: var(--bg-tertiary);
            border: 1px solid var(--border-color);
        }

        .context-key {
            font-size: 10px;
            color: var(--cyan);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .context-value {
            font-size: 11px;
            color: var(--text-primary);
            font-family: var(--font-mono);
        }

        .detail-actions {
            padding: 20px;
            border-top: 1px solid var(--border-color);
            display: flex;
            gap: 12px;
        }

        .detail-actions .btn {
            flex: 1;
            justify-content: center;
        }

        /* Empty States */
        .empty-state {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
            color: var(--text-muted);
            text-align: center;
            padding: 40px;
        }

        .empty-icon {
            font-size: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
        }

        .empty-title {
            font-family: var(--font-display);
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: var(--text-secondary);
            margin-bottom: 8px;
        }

        .empty-text {
            font-size: 12px;
        }

        /* Scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        ::-webkit-scrollbar-track {
            background: var(--bg-primary);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--border-color);
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--amber-dim);
        }

        /* Loading States */
        .skeleton {
            background: linear-gradient(
                90deg,
                var(--bg-tertiary) 0%,
                var(--bg-hover) 50%,
                var(--bg-tertiary) 100%
            );
            background-size: 200% 100%;
            animation: data-stream 1.5s infinite;
        }

        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(10, 10, 11, 0.9);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 10000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.2s ease;
        }

        .loading-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .loading-spinner {
            width: 48px;
            height: 48px;
            border: 2px solid var(--border-color);
            border-top-color: var(--amber);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .loading-text {
            margin-top: 16px;
            font-family: var(--font-display);
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: var(--amber);
        }

        /* Toast Notifications */
        .toast-container {
            position: fixed;
            bottom: 24px;
            right: 24px;
            display: flex;
            flex-direction: column;
            gap: 8px;
            z-index: 10001;
        }

        .toast {
            padding: 12px 20px;
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
            border-left: 3px solid var(--cyan);
            font-size: 12px;
            color: var(--text-primary);
            animation: slide-in 0.3s ease;
            max-width: 320px;
        }

        .toast.success { border-left-color: var(--green); }
        .toast.error { border-left-color: var(--red); }
        .toast.warning { border-left-color: var(--amber); }

        /* Responsive */
        @media (max-width: 1200px) {
            .app-container {
                grid-template-columns: 240px 1fr;
            }
            .detail-panel {
                position: fixed;
                right: 0;
                top: var(--header-height);
                height: calc(100vh - var(--header-height));
                z-index: 100;
                box-shadow: -10px 0 40px rgba(0, 0, 0, 0.5);
            }
        }

        @media (max-width: 768px) {
            .app-container {
                grid-template-columns: 1fr;
            }
            .sidebar {
                display: none;
            }
            .log-entry {
                grid-template-columns: 50px 1fr 36px;
            }
            .log-time, .log-channel {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <header class="header">
            <div class="brand">
                <div class="brand-icon"></div>
                <div>
                    <div class="brand-text">Log Lens</div>
                    <div class="brand-sub">System Monitor</div>
                </div>
            </div>
            
            <div class="header-stats">
                <div class="stat-item">
                    <div class="stat-value" id="stat-total">0</div>
                    <div class="stat-label">Total Logs</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value warning" id="stat-unresolved">0</div>
                    <div class="stat-label">Unresolved</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value danger" id="stat-errors">0</div>
                    <div class="stat-label">Errors</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value success" id="stat-resolved">0</div>
                    <div class="stat-label">Resolved</div>
                </div>
            </div>
            
            <div class="header-actions">
                <button class="btn btn-icon" id="btn-refresh" title="Refresh">
                    ⟳
                </button>
                <button class="btn btn-primary" id="btn-export">
                    ↓ Export
                </button>
            </div>
        </header>

        <aside class="sidebar">
            <div class="sidebar-section">
                <div class="sidebar-title">// Search</div>
                <div class="search-box">
                    <input type="text" class="search-input" id="search-input" placeholder="Search logs...">
                    <span class="search-icon">⌕</span>
                </div>
                <div class="filter-group" style="margin-top: 12px;">
                    <div class="filter-options">
                        <button class="filter-chip" data-operator="AND">AND</button>
                        <button class="filter-chip active" data-operator="OR">OR</button>
                    </div>
                </div>
            </div>

            <div class="sidebar-section">
                <div class="sidebar-title">// Levels</div>
                <div class="filter-group">
                    <div class="filter-options" id="level-filters">
                        <button class="filter-chip level-debug" data-level="debug">Debug</button>
                        <button class="filter-chip level-info" data-level="info">Info</button>
                        <button class="filter-chip level-warning" data-level="warning">Warn</button>
                        <button class="filter-chip level-error" data-level="error">Error</button>
                        <button class="filter-chip level-critical" data-level="critical">Critical</button>
                        <button class="filter-chip level-emergency" data-level="emergency">Emergency</button>
                    </div>
                </div>
            </div>

            <div class="sidebar-section">
                <div class="sidebar-title">// Channels</div>
                <div class="filter-group">
                    <div class="filter-options" id="channel-filters">
                        <!-- Dynamically populated -->
                    </div>
                </div>
            </div>

            <div class="sidebar-section">
                <div class="sidebar-title">// Status</div>
                <div class="filter-group">
                    <div class="filter-options">
                        <button class="filter-chip active" data-resolved="all">All</button>
                        <button class="filter-chip" data-resolved="false">Unresolved</button>
                        <button class="filter-chip" data-resolved="true">Resolved</button>
                    </div>
                </div>
            </div>

            <div class="sidebar-section" style="margin-top: auto;">
                <button class="btn" id="btn-clear-filters" style="width: 100%;">
                    Clear Filters
                </button>
            </div>
        </aside>

        <main class="main">
            <div class="log-list-container">
                <div class="log-toolbar">
                    <div class="toolbar-info">
                        <span class="results-count">
                            Showing <strong id="showing-count">0</strong> of <strong id="total-count">0</strong> logs
                        </span>
                    </div>
                    <div class="pagination" id="pagination">
                        <!-- Dynamically populated -->
                    </div>
                </div>
                <div class="log-list" id="log-list">
                    <!-- Log entries will be rendered here -->
                    <div class="empty-state">
                        <div class="empty-icon">◈</div>
                        <div class="empty-title">No Logs Found</div>
                        <div class="empty-text">Adjust your filters or refresh to load data</div>
                    </div>
                </div>
            </div>

            <div class="detail-panel" id="detail-panel">
                <div class="detail-header">
                    <div>
                        <div class="detail-title">Log Details</div>
                        <div class="detail-subtitle" id="detail-uuid">Select a log entry</div>
                    </div>
                    <button class="detail-close" id="detail-close">×</button>
                </div>
                <div class="detail-content" id="detail-content">
                    <!-- Detail content will be rendered here -->
                </div>
                <div class="detail-actions" id="detail-actions" style="display: none;">
                    <button class="btn btn-primary" id="btn-resolve">Resolve</button>
                    <button class="btn" id="btn-copy">Copy</button>
                </div>
            </div>
        </main>
    </div>

    <div class="loading-overlay" id="loading-overlay">
        <div class="loading-spinner"></div>
        <div class="loading-text">Loading...</div>
    </div>

    <div class="toast-container" id="toast-container"></div>

    <script src="{{ asset('vendor/log-lens/app.js') }}"></script>
    <script>
        // Initialize the LogLens UI
        document.addEventListener('DOMContentLoaded', () => {
            window.logLens = new LogLensUI({
                apiBaseUrl: '{{ url('api/log-lens') }}'
            });
        });
    </script>
</body>
</html>
