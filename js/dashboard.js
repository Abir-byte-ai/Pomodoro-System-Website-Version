// ============================================
// Dashboard JavaScript 
// Time Management and Pomodoro Tracker
// ============================================

// Display current date
function displayCurrentDate() {
    const el = document.getElementById('currentDate');
    if (el) el.textContent = new Date().toLocaleDateString('en-US', {
        weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
    });
}

// Load logged-in user info into sidebar
async function loadUserInfo() {
    try {
        const response = await fetch('php/get_session.php');
        const result   = await response.json();

        if (result.success) {
            const { userName, userEmail } = result.data;
            const nameEl   = document.querySelector('.user-name');
            const emailEl  = document.querySelector('.user-email');
            const avatarEl = document.querySelector('.user-avatar');
            if (nameEl)   nameEl.textContent  = userName;
            if (emailEl)  emailEl.textContent  = userEmail;
            if (avatarEl) avatarEl.textContent = userName.charAt(0).toUpperCase();
        } else {
            window.location.href = 'login.html';
        }
    } catch (error) {
        console.error('Failed to load user info:', error);
    }
}

// Load real-time dashboard statistics
async function loadDashboardStats() {
    try {
        // Fetch today's data
        const todayRes  = await fetch('php/progress.php?period=daily');
        const todayData = await todayRes.json();

        // Fetch yesterday's data for comparison
        const yesterday      = new Date();
        yesterday.setDate(yesterday.getDate() - 1);
        const yesterdayStr   = yesterday.toISOString().split('T')[0];
        const yestRes        = await fetch(`php/progress.php?startDate=${yesterdayStr}&endDate=${yesterdayStr}`);
        const yestData       = await yestRes.json();

        // Fetch this week's total minutes
        const weekRes  = await fetch('php/progress.php?period=weekly');
        const weekData = await weekRes.json();

        if (todayData.success) {
            const today    = todayData.data;
            const yest     = yestData.success ? yestData.data : null;
            const week     = weekData.success  ? weekData.data  : null;

            // Today's sessions
            const todaySessions = today.goals.sessions.current;
            const yestSessions  = yest ? yest.summary.totalSessions : 0;
            const sessionDiff   = todaySessions - yestSessions;

            animateCounter('todaySessions', todaySessions);
            updateChangeLabel(
                'sessionChange',
                sessionDiff,
                'from yesterday',
                todaySessions === 0 && yestSessions === 0
            );

            // Completed tasks today
            const todayTasks = today.summary.completedTasks;
            const yestTasks  = yest ? yest.summary.completedTasks : 0;
            const taskDiff   = todayTasks - yestTasks;

            animateCounter('tasksCompleted', todayTasks);
            updateChangeLabel(
                'taskChange',
                taskDiff,
                'from yesterday',
                todayTasks === 0 && yestTasks === 0
            );

            // Total minutes this week
            const weekMinutes = week ? week.summary.focusMinutes : 0;
            animateCounter('totalMinutes', weekMinutes);

            const minutesLabel = document.getElementById('minutesLabel');
            if (minutesLabel) {
                minutesLabel.textContent  = 'This week';
                minutesLabel.className    = 'stat-change neutral';
            }

            // Current streak
            await loadStreak();
        }
    } catch (error) {
        console.error('Failed to load dashboard stats:', error);
    }
}

// Update the +/- comparison label under each stat
function updateChangeLabel(elementId, diff, suffix, bothZero) {
    const el = document.getElementById(elementId);
    if (!el) return;

    if (bothZero) {
        el.textContent = 'No data yet';
        el.className   = 'stat-change neutral';
        return;
    }

    if (diff > 0) {
        el.textContent = `+${diff} ${suffix}`;
        el.className   = 'stat-change positive';
    } else if (diff < 0) {
        el.textContent = `${diff} ${suffix}`;
        el.className   = 'stat-change negative';
    } else {
        el.textContent = `Same as ${suffix.replace('from ', '')}`;
        el.className   = 'stat-change neutral';
    }
}

// Calculate current streak (consecutive days with at least 1 session)
async function loadStreak() {
    try {
        const response = await fetch('php/progress.php?period=monthly&days=30');
        const result   = await response.json();

        if (result.success) {
            const chartData = result.data.chartData;
            let streak = 0;
            const today = new Date();

            for (let i = 0; i < 30; i++) {
                const checkDate = new Date(today);
                checkDate.setDate(today.getDate() - i);
                const dateStr = checkDate.toISOString().split('T')[0];

                const found = chartData.find(d => d.date === dateStr && parseInt(d.sessions) > 0);
                if (found) {
                    streak++;
                } else if (i > 0) {
                    break; // streak broken
                }
            }

            animateCounter('currentStreak', streak);

            const streakLabel = document.getElementById('streakLabel');
            if (streakLabel) {
                streakLabel.textContent = streak > 0
                    ? `Day${streak > 1 ? 's' : ''} in a row! 🔥`
                    : 'Start your streak today';
                streakLabel.className = streak > 0 ? 'stat-change positive' : 'stat-change neutral';
            }
        }
    } catch (error) {
        console.error('Failed to load streak:', error);
    }
}

// Load today's tasks for the dashboard task list
async function loadTodayTasks() {
    try {
        const response = await fetch('php/tasks.php?filter=all');
        const result   = await response.json();

        if (!result.success) return;

        const tasks    = result.data.tasks;
        const taskList = document.getElementById('todayTasksList');
        if (!taskList) return;

        const displayTasks = tasks.slice(0, 5);

        if (displayTasks.length === 0) {
            taskList.innerHTML = '<p style="color:#718096;text-align:center;padding:20px;">No tasks yet. Add one!</p>';
            return;
        }

        taskList.innerHTML = displayTasks.map(task => `
            <div class="task-item ${task.status === 'completed' ? 'completed' : ''}">
                <input type="checkbox" id="dash-task-${task.taskID}" class="task-checkbox"
                    ${task.status === 'completed' ? 'checked' : ''}
                    onchange="toggleTask(${task.taskID}, this.checked)">
                <label for="dash-task-${task.taskID}" class="task-label">
                    <span class="task-title">${escapeHtml(task.title)}</span>
                    <span class="task-priority ${task.priority}">${capitalize(task.priority)}</span>
                </label>
            </div>
        `).join('');

    } catch (error) {
        console.error('Failed to load tasks:', error);
    }
}

// Toggle task from dashboard
async function toggleTask(taskId, isChecked) {
    try {
        await fetch('php/tasks.php', {
            method:  'PUT',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify({
                taskId,
                status: isChecked ? 'completed' : 'pending'
            })
        });
        loadDashboardStats();
        loadTodayTasks();
    } catch (error) {
        console.error('Failed to toggle task:', error);
    }
}

// Load recent activity (last sessions)
async function loadRecentActivity() {
    try {
        const response = await fetch('php/progress.php?period=weekly&filter=all&page=1');
        const result   = await response.json();

        if (!result.success) return;

        const sessions     = result.data.sessions.list.slice(0, 4);
        const activityList = document.querySelector('.activity-list');
        if (!activityList) return;

        if (sessions.length === 0) {
            activityList.innerHTML = '<p style="color:#718096;text-align:center;padding:20px;">No activity yet. Start a Pomodoro session!</p>';
            return;
        }

        activityList.innerHTML = sessions.map(session => {
            const isWork  = session.type === 'work';
            const icon    = isWork ? '⏱️' : (session.type === 'shortBreak' ? '☕' : '🌟');
            const iconCls = isWork ? 'work' : 'break';
            const title   = isWork
                ? `Work Session${session.taskTitle ? ' - ' + escapeHtml(session.taskTitle) : ''}`
                : (session.type === 'shortBreak' ? 'Short Break' : 'Long Break');
            const timeAgo = formatTimeAgo(session.startTime);

            return `
                <div class="activity-item">
                    <div class="activity-icon ${iconCls}">${icon}</div>
                    <div class="activity-info">
                        <p class="activity-title">${title}</p>
                        <p class="activity-time">${timeAgo}</p>
                    </div>
                    ${isWork ? `<span class="activity-duration">${session.duration} min</span>` : ''}
                </div>
            `;
        }).join('');

    } catch (error) {
        console.error('Failed to load activity:', error);
    }
}

// Animate counter from 0 up to target
function animateCounter(elementId, targetValue) {
    const el = document.getElementById(elementId);
    if (!el) return;

    const steps = 30;
    const inc   = targetValue / steps;
    let step    = 0;

    const timer = setInterval(() => {
        step++;
        el.textContent = Math.min(Math.round(inc * step), targetValue);
        if (step >= steps) clearInterval(timer);
    }, 800 / steps);
}

// Format time ago from datetime string
function formatTimeAgo(dateTimeStr) {
    const date    = new Date(dateTimeStr);
    const now     = new Date();
    const diffMin = Math.floor((now - date) / 60000);
    const diffHrs = Math.floor(diffMin / 60);
    const diffDays = Math.floor(diffHrs / 24);

    if (diffMin < 1)    return 'Just now';
    if (diffMin < 60)   return `${diffMin} minute${diffMin > 1 ? 's' : ''} ago`;
    if (diffHrs < 24)   return `${diffHrs} hour${diffHrs > 1 ? 's' : ''} ago`;
    if (diffDays === 1) return 'Yesterday';
    return `${diffDays} days ago`;
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function capitalize(str) {
    return str ? str.charAt(0).toUpperCase() + str.slice(1) : '';
}

// Buttons
document.getElementById('startTimerBtn')?.addEventListener('click', () => {
    window.location.href = 'timer.html';
});

document.getElementById('logoutBtn')?.addEventListener('click', () => {
    if (confirm('Are you sure you want to logout?')) {
        window.location.href = 'php/logout.php';
    }
});

const style = document.createElement('style');
style.textContent = `.stat-change.negative { color: #fc8181; }`;
document.head.appendChild(style);

// Initialize
async function initDashboard() {
    displayCurrentDate();
    await loadUserInfo();
    await loadDashboardStats();
    await loadTodayTasks();
    await loadRecentActivity();
}

document.addEventListener('DOMContentLoaded', initDashboard);

// Auto-refresh every 5 minutes
setInterval(() => {
    loadDashboardStats();
    loadRecentActivity();
    loadTodayTasks();
}, 300000);

// Weekly Overview Line Chart

let overviewChartInstance = null;

async function loadOverviewChart(period = 'weekly') {
    try {
        const days     = period === 'monthly' ? 30 : 7;
        const response = await fetch(`php/progress.php?period=${period}&days=${days}`);
        const result   = await response.json();

        if (!result.success) return;

        const chartData = result.data.chartData;

        // Fill in missing days with 0 so chart has no gaps
        const filledData = fillMissingDays(chartData, days);

        const labels   = filledData.map(d => formatChartLabel(d.date, period));
        const minutes  = filledData.map(d => parseInt(d.focusMinutes) || 0);
        const sessions = filledData.map(d => parseInt(d.sessions) || 0);

        renderOverviewChart(labels, minutes, sessions, period);

    } catch (error) {
        console.error('Failed to load overview chart:', error);
    }
}

// Fill in days that have no sessions with 0
function fillMissingDays(chartData, days) {
    const result = [];
    const today  = new Date();

    for (let i = days - 1; i >= 0; i--) {
        const date    = new Date(today);
        date.setDate(today.getDate() - i);
        const dateStr = date.toISOString().split('T')[0];

        const found = chartData.find(d => d.date === dateStr);
        result.push(found || { date: dateStr, focusMinutes: 0, sessions: 0 });
    }
    return result;
}

// Format date label based on period
function formatChartLabel(dateStr, period) {
    const date = new Date(dateStr + 'T00:00:00');
    if (period === 'weekly') {
        return date.toLocaleDateString('en-US', { weekday: 'short' });
    }
    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }); 
}

// Render or update the Chart.js line chart
function renderOverviewChart(labels, minutes, sessions, period) {
    const canvas = document.getElementById('overviewLineChart');
    if (!canvas) return;

    // Destroy existing chart first
    if (overviewChartInstance) {
        overviewChartInstance.destroy();
        overviewChartInstance = null;
    }

    overviewChartInstance = new Chart(canvas, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label:           'Focus Minutes',
                    data:            minutes,
                    borderColor:     '#667eea',
                    backgroundColor: 'rgba(102, 126, 234, 0.1)',
                    borderWidth:     3,
                    pointBackgroundColor: '#667eea',
                    pointBorderColor:     '#fff',
                    pointBorderWidth:     2,
                    pointRadius:          5,
                    pointHoverRadius:     8,
                    fill:            true,
                    tension:         0.4,
                    yAxisID:         'yMinutes'
                },
                {
                    label:           'Sessions',
                    data:            sessions,
                    borderColor:     '#f6ad55',
                    backgroundColor: 'rgba(246, 173, 85, 0.1)',
                    borderWidth:     2,
                    pointBackgroundColor: '#f6ad55',
                    pointBorderColor:     '#fff',
                    pointBorderWidth:     2,
                    pointRadius:          4,
                    pointHoverRadius:     7,
                    fill:            false,
                    tension:         0.4,
                    yAxisID:         'ySessions',
                    borderDash:      [5, 3]
                }
            ]
        },
        options: {
            responsive:          true,
            maintainAspectRatio: false,
            interaction: {
                mode:      'index',
                intersect: false
            },
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        pointStyleWidth: 10,
                        font:  { size: 13 },
                        color: '#4a5568',
                        padding: 20
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(45, 55, 72, 0.95)',
                    padding:         12,
                    cornerRadius:    8,
                    callbacks: {
                        label: function(context) {
                            if (context.dataset.yAxisID === 'yMinutes') {
                                const hrs = Math.floor(context.raw / 60);
                                const min = context.raw % 60;
                                const t   = hrs > 0 ? `${hrs}h ${min}m` : `${min}m`;
                                return `  Focus Time: ${t}`;
                            }
                            return `  Sessions: ${context.raw}`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid:  { color: 'rgba(0,0,0,0.05)' },
                    ticks: { color: '#718096', font: { size: 12 } }
                },
                yMinutes: {
                    type:     'linear',
                    position: 'left',
                    min:      0,
                    grid:     { color: 'rgba(0,0,0,0.05)' },
                    ticks: {
                        color: '#667eea',
                        font:  { size: 12 },
                        callback: val => val + ' min'
                    }
                },
                ySessions: {
                    type:     'linear',
                    position: 'right',
                    min:      0,
                    grid:     { drawOnChartArea: false },
                    ticks: {
                        color:     '#f6ad55',
                        font:      { size: 12 },
                        stepSize:  1,
                        callback:  val => Number.isInteger(val) ? val : ''
                    }
                }
            }
        }
    });
}

// Overview chart period toggle buttons
document.querySelectorAll('.overview-period-btn').forEach(btn => {
    btn.addEventListener('click', function () {
        document.querySelectorAll('.overview-period-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        loadOverviewChart(this.dataset.period);
    });
});

// Load chart on init
document.addEventListener('DOMContentLoaded', () => {
    loadOverviewChart('weekly');
});