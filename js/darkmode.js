// ============================================
// Dark Mode
// Time Management and Pomodoro Tracker
// ============================================

// Apply saved theme immediately to avoid flash
(function () {
    if (localStorage.getItem('theme') === 'dark') {
        document.documentElement.classList.add('dark-mode');
    }
})();

document.addEventListener('DOMContentLoaded', function () {
    // Don't add twice
    if (document.getElementById('darkModeToggle')) return;

    const btn = document.createElement('button');
    btn.id        = 'darkModeToggle';
    btn.className = 'dark-mode-toggle';
    btn.style.cssText = `
        width:100%; padding:10px 16px; margin-bottom:8px;
        border:none; border-radius:8px;
        background:rgba(255,255,255,0.08); color:inherit;
        font-size:13px; font-weight:600; cursor:pointer;
        text-align:left; transition:background 0.2s;
    `;
    btn.innerHTML = document.documentElement.classList.contains('dark-mode')
        ? '☀️ Light Mode'
        : '🌙 Dark Mode';

    btn.addEventListener('mouseenter', () => { btn.style.background = 'rgba(255,255,255,0.15)'; });
    btn.addEventListener('mouseleave', () => { btn.style.background = 'rgba(255,255,255,0.08)'; });

    btn.addEventListener('click', () => {
        const isDark = document.documentElement.classList.toggle('dark-mode');
        btn.innerHTML = isDark ? '☀️ Light Mode' : '🌙 Dark Mode';
        localStorage.setItem('theme', isDark ? 'dark' : 'light');
        refreshChartsForDarkMode();
    });

    // Insert before logout button; fall back to sidebar-footer or sidebar
    const logoutBtn     = document.getElementById('logoutBtn');
    const sidebarFooter = document.querySelector('.sidebar-footer') || document.querySelector('.sidebar');

    if (logoutBtn && logoutBtn.parentNode) {
        logoutBtn.parentNode.insertBefore(btn, logoutBtn);
    } else if (sidebarFooter) {
        sidebarFooter.appendChild(btn);
    }
});

// Re-renders charts on the current page after a theme toggle
function refreshChartsForDarkMode() {
    // Dashboard line chart
    if (typeof loadOverviewChart === 'function') {
        const activePeriodBtn = document.querySelector('.overview-period-btn.active');
        const period = activePeriodBtn ? activePeriodBtn.dataset.period : 'weekly';
        loadOverviewChart(period);
    }
    // Report bar chart
    if (typeof fetchReport === 'function') {
        const start = document.getElementById('startDate')?.value;
        const end   = document.getElementById('endDate')?.value;
        if (start && end) fetchReport(start, end);
    }
    // Progress pie chart
    if (typeof loadProgressData === 'function') {
        loadProgressData(1);
    }
}