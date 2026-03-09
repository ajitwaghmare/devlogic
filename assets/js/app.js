/**
 * Lead Management System - Client-Side JavaScript
 *
 * Handles: form validation, AJAX status updates, delete modals,
 * search debounce, sidebar toggle, Chart.js rendering,
 * toast notifications, and bulk select actions.
 *
 * @package LeadManagement
 */

(function () {
    'use strict';

    // Base URL for sub-directory deployment (injected from PHP)
    var baseUrl = (typeof BASE_URL !== 'undefined') ? BASE_URL : '';

    // ============================================================
    // Toast Notifications
    // ============================================================

    /**
     * Show a toast notification.
     * @param {string} message - The message to display.
     * @param {string} type - 'success' or 'error'.
     */
    function showToast(message, type = 'success') {
        const container = document.getElementById('toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.textContent = message;
        container.appendChild(toast);

        // Auto-remove after animation completes
        setTimeout(() => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 4000);
    }

    // ============================================================
    // Sidebar Toggle (Mobile)
    // ============================================================

    const hamburger = document.getElementById('hamburger-btn');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');

    if (hamburger && sidebar) {
        hamburger.addEventListener('click', function () {
            sidebar.classList.toggle('open');
            if (overlay) overlay.classList.toggle('active');
        });
    }

    if (overlay) {
        overlay.addEventListener('click', function () {
            sidebar.classList.remove('open');
            overlay.classList.remove('active');
        });
    }

    // ============================================================
    // Form Validation
    // ============================================================

    /**
     * Validate the lead form before submission.
     */
    const leadForm = document.getElementById('lead-form');
    if (leadForm) {
        leadForm.addEventListener('submit', function (e) {
            const name = document.getElementById('name');
            const email = document.getElementById('email');
            const phone = document.getElementById('phone');
            let errors = [];

            // Name validation
            if (name && name.value.trim().length < 2) {
                errors.push('Name must be at least 2 characters.');
            }

            // Email validation
            if (email) {
                const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailPattern.test(email.value.trim())) {
                    errors.push('Please enter a valid email address.');
                }
            }

            // Phone validation (optional, but if filled, check format)
            if (phone && phone.value.trim() !== '') {
                const phonePattern = /^[\d\s\-\+\(\)\.]{7,20}$/;
                if (!phonePattern.test(phone.value.trim())) {
                    errors.push('Please enter a valid phone number.');
                }
            }

            if (errors.length > 0) {
                e.preventDefault();
                errors.forEach(function (err) {
                    showToast(err, 'error');
                });
            }
        });
    }

    /**
     * Validate the registration form.
     */
    const registerForm = document.getElementById('register-form');
    if (registerForm) {
        registerForm.addEventListener('submit', function (e) {
            const password = document.getElementById('password');
            const confirm = document.getElementById('confirm_password');
            let errors = [];

            if (password && password.value.length < 6) {
                errors.push('Password must be at least 6 characters.');
            }
            if (password && confirm && password.value !== confirm.value) {
                errors.push('Passwords do not match.');
            }

            if (errors.length > 0) {
                e.preventDefault();
                errors.forEach(function (err) {
                    showToast(err, 'error');
                });
            }
        });
    }

    // ============================================================
    // AJAX Lead Status Updates
    // ============================================================

    const statusSelects = document.querySelectorAll('.status-select');
    statusSelects.forEach(function (select) {
        select.addEventListener('change', function () {
            const leadId = this.dataset.leadId;
            const newStatus = this.value;
            const original = this.dataset.original;

            fetch(baseUrl + '/leads/ajax-status', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `id=${encodeURIComponent(leadId)}&status=${encodeURIComponent(newStatus)}`
            })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (data.success) {
                    showToast('Status updated to ' + newStatus, 'success');
                    // Update the badge class
                    select.className = 'status-select badge badge-' + newStatus.toLowerCase();
                    select.dataset.original = newStatus;
                } else {
                    showToast(data.message || 'Failed to update status.', 'error');
                    select.value = original;
                }
            })
            .catch(function () {
                showToast('Network error. Please try again.', 'error');
                select.value = original;
            });
        });
    });

    // ============================================================
    // Delete Confirmation Modal
    // ============================================================

    const deleteModal = document.getElementById('delete-modal');
    const deleteForm = document.getElementById('delete-form');
    const deleteLeadName = document.getElementById('delete-lead-name');
    const modalClose = document.getElementById('modal-close');
    const modalCancel = document.getElementById('modal-cancel');

    // Open delete modal
    const deleteButtons = document.querySelectorAll('.delete-btn');
    deleteButtons.forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const id = this.dataset.id;
            const name = this.dataset.name;

            if (deleteLeadName) deleteLeadName.textContent = name;
            if (deleteForm) deleteForm.action = baseUrl + '/leads/delete/' + id;
            if (deleteModal) deleteModal.style.display = 'flex';
        });
    });

    // Close delete modal
    function closeDeleteModal() {
        if (deleteModal) deleteModal.style.display = 'none';
    }

    if (modalClose) modalClose.addEventListener('click', closeDeleteModal);
    if (modalCancel) modalCancel.addEventListener('click', closeDeleteModal);

    // Close modal on overlay click
    if (deleteModal) {
        deleteModal.addEventListener('click', function (e) {
            if (e.target === deleteModal) closeDeleteModal();
        });
    }

    // Close modal on Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeDeleteModal();
    });

    // ============================================================
    // Search Debounce
    // ============================================================

    const searchInput = document.getElementById('lead-search');
    let searchTimeout = null;

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function () {
                const form = document.getElementById('filters-form');
                if (form) form.submit();
            }, 300);
        });
    }

    // ============================================================
    // Bulk Select / Select All
    // ============================================================

    const selectAll = document.getElementById('select-all');
    const checkboxes = document.querySelectorAll('.lead-checkbox');
    const bulkBar = document.getElementById('bulk-bar');
    const bulkCount = document.getElementById('bulk-count');
    const bulkAction = document.getElementById('bulk-action');
    const bulkStatus = document.getElementById('bulk-status');
    const bulkSubmit = document.getElementById('bulk-submit');

    function updateBulkBar() {
        const checked = document.querySelectorAll('.lead-checkbox:checked');
        if (bulkBar) {
            bulkBar.style.display = checked.length > 0 ? 'flex' : 'none';
        }
        if (bulkCount) {
            bulkCount.textContent = checked.length;
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checkboxes.forEach(function (cb) {
                cb.checked = selectAll.checked;
            });
            updateBulkBar();
        });
    }

    checkboxes.forEach(function (cb) {
        cb.addEventListener('change', function () {
            // Update select-all state
            if (selectAll) {
                selectAll.checked = document.querySelectorAll('.lead-checkbox:checked').length === checkboxes.length;
            }
            updateBulkBar();
        });
    });

    // Show/hide bulk status dropdown based on action
    if (bulkAction) {
        bulkAction.addEventListener('change', function () {
            if (bulkStatus) {
                bulkStatus.style.display = this.value === 'status_update' ? 'inline-block' : 'none';
            }
        });
    }

    // Confirm bulk delete
    if (bulkSubmit) {
        const bulkForm = document.getElementById('bulk-form');
        if (bulkForm) {
            bulkForm.addEventListener('submit', function (e) {
                if (bulkAction && bulkAction.value === '') {
                    e.preventDefault();
                    showToast('Please select an action.', 'error');
                    return;
                }
                if (bulkAction && bulkAction.value === 'delete') {
                    if (!confirm('Are you sure you want to delete the selected leads?')) {
                        e.preventDefault();
                    }
                }
            });
        }
    }

    // ============================================================
    // Chart.js Rendering (Dashboard)
    // ============================================================

    if (typeof window.dashboardData !== 'undefined' && typeof Chart !== 'undefined') {
        var dd = window.dashboardData;

        // ---- Doughnut Center Text Plugin ----
        var centerTextPlugin = {
            id: 'centerText',
            afterDraw: function (chart) {
                if (chart.config.type !== 'doughnut') return;
                var total = chart.config.options.plugins.centerText
                    ? chart.config.options.plugins.centerText.text
                    : null;
                if (total === null || total === undefined) return;
                var ctx = chart.ctx;
                var centerX = (chart.chartArea.left + chart.chartArea.right) / 2;
                var centerY = (chart.chartArea.top + chart.chartArea.bottom) / 2;
                ctx.save();
                ctx.font = 'bold 1.4rem -apple-system, BlinkMacSystemFont, sans-serif';
                ctx.fillStyle = '#2c3e50';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(total, centerX, centerY - 8);
                ctx.font = '0.7rem -apple-system, BlinkMacSystemFont, sans-serif';
                ctx.fillStyle = '#6c757d';
                ctx.fillText('Total', centerX, centerY + 12);
                ctx.restore();
            }
        };
        Chart.register(centerTextPlugin);

        var fallbackColors = [
            '#3498db', '#27ae60', '#f39c12', '#e74c3c',
            '#9b59b6', '#1abc9c', '#e67e22', '#34495e'
        ];

        // ---- Status Doughnut Chart (enhanced with DB colors + center text) ----
        var statusCtx = document.getElementById('statusChart');
        if (statusCtx) {
            var statusChartColors = dd.statusColors && dd.statusColors.length
                ? dd.statusColors
                : fallbackColors.slice(0, dd.statusLabels.length);

            new Chart(statusCtx.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: dd.statusLabels,
                    datasets: [{
                        data: dd.statusData,
                        backgroundColor: statusChartColors,
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '60%',
                    plugins: {
                        centerText: { text: dd.totalLeads || 0 },
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 15,
                                font: { size: 12 },
                                generateLabels: function (chart) {
                                    var data = chart.data;
                                    return data.labels.map(function (label, i) {
                                        var value = data.datasets[0].data[i] || 0;
                                        return {
                                            text: label + ' (' + value + ')',
                                            fillStyle: data.datasets[0].backgroundColor[i],
                                            strokeStyle: '#fff',
                                            lineWidth: 2,
                                            hidden: false,
                                            index: i
                                        };
                                    });
                                }
                            }
                        }
                    }
                }
            });
        }

        // ---- Source Horizontal Bar Chart (enhanced) ----
        var sourceCtx = document.getElementById('sourceChart');
        if (sourceCtx) {
            // Generate gradient palette based on primary color
            var sourceColors = dd.sourceLabels.map(function (_, i, arr) {
                var opacity = 1.0 - (i * 0.08);
                opacity = Math.max(0.4, opacity);
                return 'rgba(52, 152, 219, ' + opacity + ')';
            });

            var sourceChartInstance = new Chart(sourceCtx.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: dd.sourceLabels,
                    datasets: [{
                        label: 'Leads',
                        data: dd.sourceData,
                        backgroundColor: sourceColors,
                        borderRadius: 4,
                        maxBarThickness: 30
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            ticks: { stepSize: 1, font: { size: 11 } },
                            grid: { color: '#eee' }
                        },
                        y: {
                            ticks: { font: { size: 11 } },
                            grid: { display: false }
                        }
                    },
                    animation: {
                        onComplete: function () {
                            // Draw data labels on bars
                            var ctx = sourceChartInstance.ctx;
                            ctx.save();
                            ctx.font = 'bold 11px -apple-system, BlinkMacSystemFont, sans-serif';
                            ctx.fillStyle = '#2c3e50';
                            ctx.textBaseline = 'middle';
                            sourceChartInstance.data.datasets.forEach(function (dataset, di) {
                                var meta = sourceChartInstance.getDatasetMeta(di);
                                meta.data.forEach(function (bar, index) {
                                    var value = dataset.data[index];
                                    if (value > 0) {
                                        ctx.fillText(value, bar.x + 5, bar.y);
                                    }
                                });
                            });
                            ctx.restore();
                        }
                    }
                }
            });
        }

        // ---- Trend Line/Area Chart (NEW) ----
        var trendCtx = document.getElementById('trendChart');
        if (trendCtx && dd.trendLabels && dd.trendData) {
            // Format dates as 'MMM DD'
            var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
            var formattedLabels = dd.trendLabels.map(function (d) {
                var parts = d.split('-');
                return months[parseInt(parts[1], 10) - 1] + ' ' + parseInt(parts[2], 10);
            });

            new Chart(trendCtx.getContext('2d'), {
                type: 'line',
                data: {
                    labels: formattedLabels,
                    datasets: [{
                        label: 'Leads Created',
                        data: dd.trendData,
                        borderColor: '#3498db',
                        backgroundColor: 'rgba(52, 152, 219, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        pointBackgroundColor: '#3498db',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                title: function (items) {
                                    return items[0].label;
                                },
                                label: function (item) {
                                    return item.raw + ' lead' + (item.raw !== 1 ? 's' : '') + ' created';
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: {
                                font: { size: 10 },
                                maxRotation: 45,
                                autoSkip: true,
                                maxTicksLimit: 15
                            },
                            grid: { display: false }
                        },
                        y: {
                            beginAtZero: true,
                            ticks: { stepSize: 1, font: { size: 11 } },
                            grid: { color: '#f0f0f0' }
                        }
                    }
                }
            });
        }

        // ---- Priority Pie Chart (NEW) ----
        var priorityCtx = document.getElementById('priorityChart');
        if (priorityCtx && dd.priorityLabels && dd.priorityData) {
            var priorityColors = {
                'Low': '#adb5bd',
                'Medium': '#17a2b8',
                'High': '#f39c12',
                'Urgent': '#e74c3c'
            };
            var pColors = dd.priorityLabels.map(function (l) {
                return priorityColors[l] || '#6c757d';
            });

            new Chart(priorityCtx.getContext('2d'), {
                type: 'pie',
                data: {
                    labels: dd.priorityLabels,
                    datasets: [{
                        data: dd.priorityData,
                        backgroundColor: pColors,
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 15,
                                font: { size: 12 },
                                generateLabels: function (chart) {
                                    var data = chart.data;
                                    return data.labels.map(function (label, i) {
                                        var value = data.datasets[0].data[i] || 0;
                                        return {
                                            text: label + ' (' + value + ')',
                                            fillStyle: data.datasets[0].backgroundColor[i],
                                            strokeStyle: '#fff',
                                            lineWidth: 2,
                                            hidden: false,
                                            index: i
                                        };
                                    });
                                }
                            }
                        }
                    }
                }
            });
        }
    }

    // ================================================================
    // V3 Auth Enhancements
    // ================================================================

    // ---------- Password Strength Meter ----------
    function initPasswordStrength() {
        var passwordInput = document.getElementById('password');
        var strengthBar   = document.getElementById('strength-bar');
        var strengthText  = document.getElementById('strength-text');

        if (!passwordInput || !strengthBar) return;

        passwordInput.addEventListener('input', function () {
            var pw = this.value;
            var score = 0;
            var checks = {
                length:  pw.length >= 8,
                upper:   /[A-Z]/.test(pw),
                lower:   /[a-z]/.test(pw),
                digit:   /[0-9]/.test(pw),
                special: /[!@#$%^&*()_+\-=]/.test(pw)
            };

            // Update requirement list items
            Object.keys(checks).forEach(function (key) {
                var el = document.getElementById('req-' + key);
                if (el) {
                    el.className = checks[key] ? 'req-met' : 'req-unmet';
                }
            });

            // Calculate score
            if (checks.length)  score++;
            if (checks.upper)   score++;
            if (checks.lower)   score++;
            if (checks.digit)   score++;
            if (checks.special) score++;
            if (pw.length >= 12) score++; // bonus for length

            // Determine strength level
            var level = 'weak';
            var label = 'Weak';
            if (score >= 6) {
                level = 'strong'; label = 'Strong';
            } else if (score >= 4) {
                level = 'good'; label = 'Good';
            } else if (score >= 3) {
                level = 'fair'; label = 'Fair';
            }

            // Update UI
            strengthBar.className = 'strength-bar strength-' + level;

            if (strengthText) {
                strengthText.textContent = pw.length > 0 ? label : '';
                strengthText.className   = 'strength-text strength-' + level;
            }
        });
    }

    // ---------- Session Timeout Warning ----------
    function initSessionTimeout() {
        if (typeof SESSION_TIMEOUT === 'undefined') return;
        if (!document.getElementById('session-timeout-modal')) return;

        var sessionTimeout = SESSION_TIMEOUT || 1800;
        var warningTime    = SESSION_WARNING || 120;
        var lastActivity   = Date.now();
        var warningTimer   = null;
        var countdownTimer = null;
        var remaining      = 0;

        var modal     = document.getElementById('session-timeout-modal');
        var countdown = document.getElementById('session-timeout-countdown');
        var extendBtn = document.getElementById('session-extend-btn');

        // Track activity
        ['click', 'keypress', 'scroll', 'mousemove'].forEach(function (evt) {
            document.addEventListener(evt, function () {
                lastActivity = Date.now();
            }, { passive: true });
        });

        function checkTimeout() {
            var elapsed = (Date.now() - lastActivity) / 1000;
            var timeLeft = sessionTimeout - elapsed;

            if (timeLeft <= 0) {
                // Session expired, redirect
                window.location.href = (typeof BASE_URL !== 'undefined' ? BASE_URL : '') + '/logout';
                return;
            }

            if (timeLeft <= warningTime && modal.style.display === 'none') {
                showWarning(Math.floor(timeLeft));
            }
        }

        function showWarning(seconds) {
            remaining = seconds;
            modal.style.display = 'flex';
            updateCountdown();

            countdownTimer = setInterval(function () {
                remaining--;
                updateCountdown();
                if (remaining <= 0) {
                    clearInterval(countdownTimer);
                    window.location.href = (typeof BASE_URL !== 'undefined' ? BASE_URL : '') + '/logout';
                }
            }, 1000);
        }

        function updateCountdown() {
            if (countdown) countdown.textContent = remaining;
        }

        function extendSession() {
            modal.style.display = 'none';
            if (countdownTimer) clearInterval(countdownTimer);
            lastActivity = Date.now();

            // Ping server to extend session
            var xhr = new XMLHttpRequest();
            xhr.open('POST', (typeof BASE_URL !== 'undefined' ? BASE_URL : '') + '/session/refresh');
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send('');
        }

        if (extendBtn) {
            extendBtn.addEventListener('click', extendSession);
        }

        // Check every 30 seconds
        warningTimer = setInterval(checkTimeout, 30000);
    }

    // ---------- Initialize V3 features ----------
    initPasswordStrength();
    initSessionTimeout();

})();
