<footer style="
    background: var(--bg-secondary);
    border-top: 1px solid var(--border-color);
    padding: 20px 30px;
    margin-top: auto;
    text-align: center;
    color: var(--text-muted);
    font-size: 0.9rem;
">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <div>
            © 2025 IT Unit. Tuned by Claude AI with Sonnet 4
        </div>
        <div id="realtime-clock" style="font-weight: 500; color: var(--text-secondary);">
            <!-- Real-time clock will be inserted here -->
        </div>
    </div>
</footer>

<script>
    // Real-time clock function
    function updateClock() {
        const now = new Date();
        const options = {
            timeZone: 'Asia/Kuala_Lumpur',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: true
        };
        
        const timeString = now.toLocaleString('en-MY', options);
        const clockElement = document.getElementById('realtime-clock');
        if (clockElement) {
            clockElement.textContent = timeString;
        }
    }
    
    // Update clock immediately and then every second
    updateClock();
    setInterval(updateClock, 1000);
</script>

<style>
    /* Footer responsive styles */
    @media (max-width: 768px) {
        footer > div {
            flex-direction: column;
            text-align: center;
        }
    }
    
    /* Ensure main content area pushes footer to bottom */
    .dashboard-container {
        min-height: 100vh;
        display: flex;
        flex-direction: column;
    }
    
    .main-content {
        display: flex;
        flex-direction: column;
        min-height: 100vh;
    }
    
    .dashboard-content {
        flex: 1;
    }
</style>