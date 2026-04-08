/**
 * LogLens UI - High-Performance Log Viewer
 * Vanilla JS, no dependencies for maximum performance
 */

class LogLensUI {
    constructor(options = {}) {
        this.apiBaseUrl = options.apiBaseUrl || '/api/log-lens';
        this.state = {
            logs: [],
            selectedLog: null,
            filters: {
                level: [],
                channel: [],
                resolved: 'all',
                search: '',
                operator: 'OR'
            },
            pagination: {
                current: 1,
                last: 1,
                perPage: 50,
                total: 0
            },
            stats: {
                total: 0,
                resolved: 0,
                unresolved: 0,
                byLevel: {},
                byChannel: {}
            },
            channels: [],
            loading: false
        };
        
        // Cache for API responses
        this.cache = new Map();
        this.cacheTimeout = 30000; // 30 seconds
        
        // Debounce timers
        this.debounceTimers = {};
        
        this.init();
    }
    
    init() {
        this.bindElements();
        this.bindEvents();
        this.loadInitialData();
    }
    
    bindElements() {
        // Main containers
        this.logList = document.getElementById('log-list');
        this.detailPanel = document.getElementById('detail-panel');
        this.detailContent = document.getElementById('detail-content');
        this.detailActions = document.getElementById('detail-actions');
        this.pagination = document.getElementById('pagination');
        this.toastContainer = document.getElementById('toast-container');
        this.loadingOverlay = document.getElementById('loading-overlay');
        
        // Stats
        this.statTotal = document.getElementById('stat-total');
        this.statResolved = document.getElementById('stat-resolved');
        this.statUnresolved = document.getElementById('stat-unresolved');
        this.statErrors = document.getElementById('stat-errors');
        
        // Counts
        this.showingCount = document.getElementById('showing-count');
        this.totalCount = document.getElementById('total-count');
        
        // Inputs
        this.searchInput = document.getElementById('search-input');
        this.channelFilters = document.getElementById('channel-filters');
    }
    
    bindEvents() {
        // Search with debounce
        this.searchInput?.addEventListener('input', (e) => {
            this.debounce('search', () => {
                this.state.filters.search = e.target.value;
                this.state.pagination.current = 1;
                this.loadLogs();
            }, 300);
        });
        
        // Level filters
        document.querySelectorAll('#level-filters .filter-chip').forEach(chip => {
            chip.addEventListener('click', () => {
                const level = chip.dataset.level;
                const index = this.state.filters.level.indexOf(level);
                
                if (index > -1) {
                    this.state.filters.level.splice(index, 1);
                    chip.classList.remove('active');
                } else {
                    this.state.filters.level.push(level);
                    chip.classList.add('active');
                }
                
                this.state.pagination.current = 1;
                this.loadLogs();
            });
        });
        
        // Operator toggle
        document.querySelectorAll('[data-operator]').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('[data-operator]').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                this.state.filters.operator = btn.dataset.operator;
                if (this.state.filters.search) {
                    this.loadLogs();
                }
            });
        });
        
        // Status filter
        document.querySelectorAll('[data-resolved]').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('[data-resolved]').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                this.state.filters.resolved = btn.dataset.resolved;
                this.state.pagination.current = 1;
                this.loadLogs();
            });
        });
        
        // Clear filters
        document.getElementById('btn-clear-filters')?.addEventListener('click', () => {
            this.clearFilters();
        });
        
        // Refresh
        document.getElementById('btn-refresh')?.addEventListener('click', () => {
            this.refresh();
        });
        
        // Export
        document.getElementById('btn-export')?.addEventListener('click', () => {
            this.exportLogs();
        });
        
        // Close detail
        document.getElementById('detail-close')?.addEventListener('click', () => {
            this.closeDetail();
        });
        
        // Resolve action
        document.getElementById('btn-resolve')?.addEventListener('click', () => {
            this.toggleResolve();
        });
        
        // Copy action
        document.getElementById('btn-copy')?.addEventListener('click', () => {
            this.copyLogDetails();
        });
        
        // Log list click (event delegation)
        this.logList?.addEventListener('click', (e) => {
            const entry = e.target.closest('.log-entry');
            if (entry) {
                const uuid = entry.dataset.uuid;
                this.selectLog(uuid);
            }
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                this.closeDetail();
            }
            if (e.key === 'r' && e.ctrlKey) {
                e.preventDefault();
                this.refresh();
            }
        });
    }
    
    // Debounce utility
    debounce(key, fn, delay) {
        if (this.debounceTimers[key]) {
            clearTimeout(this.debounceTimers[key]);
        }
        this.debounceTimers[key] = setTimeout(fn, delay);
    }
    
    // API request with caching
    async fetch(endpoint, options = {}, useCache = false) {
        const url = `${this.apiBaseUrl}${endpoint}`;
        const cacheKey = `${url}:${JSON.stringify(options)}`;
        
        if (useCache && this.cache.has(cacheKey)) {
            const cached = this.cache.get(cacheKey);
            if (Date.now() - cached.timestamp < this.cacheTimeout) {
                return cached.data;
            }
            this.cache.delete(cacheKey);
        }
        
        this.setLoading(true);
        
        try {
            const response = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                ...options
            });
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const data = await response.json();
            
            if (useCache) {
                this.cache.set(cacheKey, { data, timestamp: Date.now() });
            }
            
            return data;
        } catch (error) {
            this.showToast(error.message, 'error');
            throw error;
        } finally {
            this.setLoading(false);
        }
    }
    
    async loadInitialData() {
        await Promise.all([
            this.loadStats(),
            this.loadChannels(),
            this.loadLogs()
        ]);
    }
    
    async loadStats() {
        try {
            const data = await this.fetch('/stats/summary', {}, true);
            this.state.stats = data;
            this.updateStatsUI();
        } catch (e) {
            console.error('Failed to load stats:', e);
        }
    }
    
    async loadChannels() {
        // Extract channels from stats
        if (this.state.stats.byChannel) {
            this.state.channels = Object.keys(this.state.stats.byChannel);
            this.renderChannelFilters();
        }
    }
    
    async loadLogs() {
        try {
            const params = new URLSearchParams();
            
            if (this.state.filters.level.length) {
                params.append('level', this.state.filters.level.join(','));
            }
            
            if (this.state.filters.channel.length) {
                params.append('channel', this.state.filters.channel.join(','));
            }
            
            if (this.state.filters.resolved !== 'all') {
                params.append('resolved', this.state.filters.resolved);
            }
            
            if (this.state.filters.search) {
                params.append('search', this.state.filters.search);
                params.append('operator', this.state.filters.operator);
            }
            
            params.append('page', this.state.pagination.current);
            params.append('per_page', this.state.pagination.perPage);
            params.append('withContexts', 'false');
            params.append('withResolution', 'true');
            
            const data = await this.fetch(`/logs?${params}`);
            
            this.state.logs = data.data || [];
            this.state.pagination = {
                current: data.current_page || 1,
                last: data.last_page || 1,
                perPage: data.per_page || 50,
                total: data.total || 0,
                from: data.from || 0,
                to: data.to || 0
            };
            
            this.renderLogs();
            this.renderPagination();
            this.updateCounts();
        } catch (e) {
            console.error('Failed to load logs:', e);
        }
    }
    
    renderLogs() {
        if (!this.state.logs.length) {
            this.logList.innerHTML = `
                <div class="empty-state">
                    <div class="empty-icon">◈</div>
                    <div class="empty-title">No Logs Found</div>
                    <div class="empty-text">Adjust your filters or refresh to load data</div>
                </div>
            `;
            return;
        }
        
        const fragment = document.createDocumentFragment();
        
        this.state.logs.forEach((log, index) => {
            const el = this.createLogEntryElement(log, index);
            fragment.appendChild(el);
        });
        
        this.logList.innerHTML = '';
        this.logList.appendChild(fragment);
    }
    
    createLogEntryElement(log, index) {
        const div = document.createElement('div');
        div.className = `log-entry ${log.resolved_at ? 'resolved' : ''} ${this.state.selectedLog?.uuid === log.uuid ? 'selected' : ''}`;
        div.dataset.uuid = log.uuid;
        div.style.animationDelay = `${index * 0.03}s`;
        
        const date = new Date(log.created_at);
        const timeStr = date.toLocaleTimeString('en-US', { 
            hour12: false, 
            hour: '2-digit', 
            minute: '2-digit',
            second: '2-digit'
        });
        
        const levelClass = log.level_name?.toLowerCase() || 'debug';
        
        div.innerHTML = `
            <div class="log-level ${levelClass}">${log.level_name || 'DEBUG'}</div>
            <div class="log-time">${timeStr}</div>
            <div class="log-message">${this.escapeHtml(log.message?.substring(0, 100) || '')}</div>
            <div class="log-channel">${log.channel || 'app'}</div>
            <div class="log-status">
                <div class="status-dot ${log.resolved_at ? 'resolved' : 'unresolved'}"></div>
            </div>
        `;
        
        return div;
    }
    
    renderPagination() {
        const { current, last, total } = this.state.pagination;
        
        if (last <= 1) {
            this.pagination.innerHTML = '';
            return;
        }
        
        let html = '';
        
        // Previous button
        html += `<button class="page-btn" ${current === 1 ? 'disabled' : ''} data-page="${current - 1}">‹</button>`;
        
        // Page numbers (simplified for performance)
        const maxVisible = 5;
        let start = Math.max(1, current - Math.floor(maxVisible / 2));
        let end = Math.min(last, start + maxVisible - 1);
        
        if (end - start < maxVisible - 1) {
            start = Math.max(1, end - maxVisible + 1);
        }
        
        if (start > 1) {
            html += `<button class="page-btn" data-page="1">1</button>`;
            if (start > 2) html += `<span class="page-btn" disabled>...</span>`;
        }
        
        for (let i = start; i <= end; i++) {
            html += `<button class="page-btn ${i === current ? 'active' : ''}" data-page="${i}">${i}</button>`;
        }
        
        if (end < last) {
            if (end < last - 1) html += `<span class="page-btn" disabled>...</span>`;
            html += `<button class="page-btn" data-page="${last}">${last}</button>`;
        }
        
        // Next button
        html += `<button class="page-btn" ${current === last ? 'disabled' : ''} data-page="${current + 1}">›</button>`;
        
        this.pagination.innerHTML = html;
        
        // Bind click events
        this.pagination.querySelectorAll('[data-page]').forEach(btn => {
            btn.addEventListener('click', () => {
                const page = parseInt(btn.dataset.page);
                if (page !== this.state.pagination.current) {
                    this.state.pagination.current = page;
                    this.loadLogs();
                    this.logList.scrollTop = 0;
                }
            });
        });
    }
    
    renderChannelFilters() {
        const html = this.state.channels.map(channel => `
            <button class="filter-chip" data-channel="${channel}">${channel}</button>
        `).join('');
        
        this.channelFilters.innerHTML = html;
        
        // Bind events
        this.channelFilters.querySelectorAll('[data-channel]').forEach(chip => {
            chip.addEventListener('click', () => {
                const channel = chip.dataset.channel;
                const index = this.state.filters.channel.indexOf(channel);
                
                if (index > -1) {
                    this.state.filters.channel.splice(index, 1);
                    chip.classList.remove('active');
                } else {
                    this.state.filters.channel.push(channel);
                    chip.classList.add('active');
                }
                
                this.state.pagination.current = 1;
                this.loadLogs();
            });
        });
    }
    
    async selectLog(uuid) {
        // Update UI selection
        this.logList.querySelectorAll('.log-entry').forEach(el => {
            el.classList.toggle('selected', el.dataset.uuid === uuid);
        });
        
        try {
            const log = await this.fetch(`/logs/${uuid}`);
            this.state.selectedLog = log;
            this.renderDetail(log);
            this.detailPanel.classList.add('open');
        } catch (e) {
            console.error('Failed to load log details:', e);
        }
    }
    
    renderDetail(log) {
        const date = new Date(log.created_at);
        const dateStr = date.toLocaleString('en-US', {
            year: 'numeric',
            month: 'short',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
        });
        
        document.getElementById('detail-uuid').textContent = log.uuid;
        
        let contextsHtml = '';
        if (log.contexts?.length) {
            contextsHtml = log.contexts.map(ctx => `
                <div class="context-item">
                    <span class="context-key">${this.escapeHtml(ctx.key)}</span>
                    <span class="context-value">${this.formatValue(ctx.value)}</span>
                </div>
            `).join('');
        } else {
            contextsHtml = '<p style="color: var(--text-muted); font-size: 11px;">No context data</p>';
        }
        
        let resolutionHtml = '';
        if (log.resolution) {
            const resDate = new Date(log.resolution.created_at);
            resolutionHtml = `
                <div class="detail-section">
                    <div class="detail-section-title">// Resolution</div>
                    <div class="detail-field">
                        <div class="detail-field-label">Resolved At</div>
                        <div class="detail-field-value">${resDate.toLocaleString()}</div>
                    </div>
                    ${log.resolution.resolution_notes ? `
                        <div class="detail-field">
                            <div class="detail-field-label">Notes</div>
                            <div class="detail-field-value">${this.escapeHtml(log.resolution.resolution_notes)}</div>
                        </div>
                    ` : ''}
                </div>
            `;
        }
        
        this.detailContent.innerHTML = `
            <div class="detail-section">
                <div class="detail-section-title">// Information</div>
                <div class="detail-field">
                    <div class="detail-field-label">Timestamp</div>
                    <div class="detail-field-value">${dateStr}</div>
                </div>
                <div class="detail-field">
                    <div class="detail-field-label">Level</div>
                    <div class="detail-field-value" style="color: var(--level-${log.level_name?.toLowerCase() || 'debug'})">
                        ${log.level_name || 'DEBUG'}
                    </div>
                </div>
                <div class="detail-field">
                    <div class="detail-field-label">Channel</div>
                    <div class="detail-field-value">${log.channel || 'app'}</div>
                </div>
                ${log.exception_class ? `
                    <div class="detail-field">
                        <div class="detail-field-label">Exception Class</div>
                        <div class="detail-field-value" style="color: var(--magenta)">${log.exception_class}</div>
                    </div>
                ` : ''}
                ${log.file ? `
                    <div class="detail-field">
                        <div class="detail-field-label">Location</div>
                        <div class="detail-field-value">${log.file}${log.line ? `:${log.line}` : ''}</div>
                    </div>
                ` : ''}
            </div>
            
            <div class="detail-section">
                <div class="detail-section-title">// Message</div>
                <div class="detail-field-value code">${this.escapeHtml(log.message || '')}</div>
            </div>
            
            <div class="detail-section">
                <div class="detail-section-title">// Context</div>
                <div class="context-list">
                    ${contextsHtml}
                </div>
            </div>
            
            ${resolutionHtml}
        `;
        
        this.detailActions.style.display = 'flex';
        
        // Update resolve button
        const resolveBtn = document.getElementById('btn-resolve');
        if (log.resolved_at) {
            resolveBtn.textContent = 'Unresolve';
            resolveBtn.classList.remove('btn-primary');
        } else {
            resolveBtn.textContent = 'Resolve';
            resolveBtn.classList.add('btn-primary');
        }
    }
    
    closeDetail() {
        this.detailPanel.classList.remove('open');
        this.state.selectedLog = null;
        this.logList.querySelectorAll('.log-entry').forEach(el => {
            el.classList.remove('selected');
        });
    }
    
    async toggleResolve() {
        if (!this.state.selectedLog) return;
        
        const log = this.state.selectedLog;
        const isResolved = !!log.resolved_at;
        
        try {
            const endpoint = isResolved 
                ? `/logs/${log.uuid}/unresolve`
                : `/logs/${log.uuid}/resolve`;
            
            const method = isResolved ? 'POST' : 'POST';
            const body = isResolved ? null : JSON.stringify({ resolver: 'user', notes: '' });
            
            await this.fetch(endpoint, {
                method,
                headers: body ? { 'Content-Type': 'application/json' } : {},
                body
            });
            
            // Update local state
            log.resolved_at = isResolved ? null : new Date().toISOString();
            
            // Refresh UI
            this.renderDetail(log);
            this.loadLogs();
            this.loadStats();
            
            this.showToast(isResolved ? 'Log unresolved' : 'Log resolved', 'success');
        } catch (e) {
            console.error('Failed to toggle resolve:', e);
            this.showToast('Failed to update status', 'error');
        }
    }
    
    async copyLogDetails() {
        if (!this.state.selectedLog) return;
        
        const log = this.state.selectedLog;
        const text = JSON.stringify(log, null, 2);
        
        try {
            await navigator.clipboard.writeText(text);
            this.showToast('Copied to clipboard', 'success');
        } catch (e) {
            this.showToast('Failed to copy', 'error');
        }
    }
    
    async exportLogs() {
        try {
            const filter = {};
            if (this.state.filters.level.length) filter.level = this.state.filters.level;
            if (this.state.filters.channel.length) filter.channel = this.state.filters.channel;
            
            const response = await fetch(`${this.apiBaseUrl}/export`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ filter, format: 'json' })
            });
            
            if (!response.ok) throw new Error('Export failed');
            
            const blob = await response.blob();
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `logs-${new Date().toISOString().split('T')[0]}.json`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
            
            this.showToast('Export downloaded', 'success');
        } catch (e) {
            console.error('Export failed:', e);
            this.showToast('Export failed', 'error');
        }
    }
    
    clearFilters() {
        this.state.filters = {
            level: [],
            channel: [],
            resolved: 'all',
            search: '',
            operator: 'OR'
        };
        this.state.pagination.current = 1;
        
        // Reset UI
        this.searchInput.value = '';
        document.querySelectorAll('.filter-chip').forEach(chip => {
            chip.classList.remove('active');
        });
        document.querySelectorAll('[data-resolved="all"]').forEach(btn => {
            btn.classList.add('active');
        });
        
        this.loadLogs();
    }
    
    refresh() {
        this.cache.clear();
        this.loadInitialData();
        this.showToast('Data refreshed', 'success');
    }
    
    updateStatsUI() {
        const { stats } = this.state;
        
        this.animateNumber(this.statTotal, stats.total || 0);
        this.animateNumber(this.statResolved, stats.resolved || 0);
        this.animateNumber(this.statUnresolved, stats.unresolved || 0);
        
        const errors = (stats.byLevel?.error || 0) + (stats.byLevel?.critical || 0) + (stats.byLevel?.emergency || 0);
        this.animateNumber(this.statErrors, errors);
    }
    
    updateCounts() {
        const { from, to, total } = this.state.pagination;
        this.showingCount.textContent = total ? `${from}-${to}` : '0';
        this.totalCount.textContent = total;
    }
    
    animateNumber(element, target) {
        if (!element) return;
        
        const start = parseInt(element.textContent) || 0;
        const diff = target - start;
        const duration = 500;
        const startTime = performance.now();
        
        const animate = (currentTime) => {
            const elapsed = currentTime - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const easeOut = 1 - Math.pow(1 - progress, 3);
            const current = Math.round(start + diff * easeOut);
            
            element.textContent = current.toLocaleString();
            
            if (progress < 1) {
                requestAnimationFrame(animate);
            }
        };
        
        requestAnimationFrame(animate);
    }
    
    setLoading(loading) {
        this.state.loading = loading;
        if (this.loadingOverlay) {
            this.loadingOverlay.classList.toggle('active', loading);
        }
    }
    
    showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.textContent = message;
        
        this.toastContainer.appendChild(toast);
        
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }
    
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    formatValue(value) {
        if (value === null) return 'null';
        if (typeof value === 'object') {
            return JSON.stringify(value).substring(0, 50);
        }
        return String(value).substring(0, 50);
    }
}

// Auto-refresh every 30 seconds
setInterval(() => {
    if (window.logLens && !window.logLens.state.loading) {
        window.logLens.loadStats();
    }
}, 30000);
