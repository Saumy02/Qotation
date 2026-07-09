// Theme Toggle & Color Theme Switcher
(function() {
    // Available color themes
    const colorThemes = ['blue', 'purple', 'green', 'orange', 'navy'];
    
    // Theme names for display
    const themeNames = { 
        blue: 'Sky Blue', 
        purple: 'Royal Purple', 
        green: 'Emerald Green', 
        orange: 'Sunset Orange', 
        navy: 'Corporate Navy' 
    };
    
    // Function to set light/dark theme
    function setTheme(theme) {
        if (theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-theme');
        }
    }
    
    // Global function to set color theme
    window.setColorTheme = function(colorTheme) {
        document.documentElement.setAttribute('data-color-theme', colorTheme);
        
        const colors = {
            blue: { primary: '#0ea5e9', gradient: 'linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%)' },
            purple: { primary: '#8b5cf6', gradient: 'linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%)' },
            green: { primary: '#22c55e', gradient: 'linear-gradient(135deg, #22c55e 0%, #16a34a 100%)' },
            orange: { primary: '#f97316', gradient: 'linear-gradient(135deg, #f97316 0%, #ea580c 100%)' },
            navy: { primary: '#1e40af', gradient: 'linear-gradient(135deg, #1e40af 0%, #1e3a8a 100%)' }
        };
        
        const theme = colors[colorTheme];
        
        // Set CSS variables on root
        const root = document.querySelector(':root');
        if (root) {
            root.style.setProperty('--accent-color', theme.primary);
            root.style.setProperty('--gradient-primary', theme.gradient);
        }
        
        // Update theme name display if it exists
        const themeNameDisplay = document.getElementById('currentThemeName');
        if (themeNameDisplay) {
            themeNameDisplay.textContent = themeNames[colorTheme];
        }
        
        // Save to localStorage
        localStorage.setItem('colorTheme', colorTheme);
        
        // Dispatch event for other components
        window.dispatchEvent(new CustomEvent('themeChanged', { detail: { theme: colorTheme } }));
        
        console.log('Theme changed to:', colorTheme);
    };
    
    // Global toggle dark mode function
    window.toggleDarkMode = function() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
        setTheme(newTheme);
        localStorage.setItem('theme', newTheme);
        
        // Update button text if exists
        const darkBtn = document.querySelector('.theme-toggle');
        if (darkBtn) {
            darkBtn.innerHTML = newTheme === 'dark' ? '☀️ Light' : '🌙 Dark';
        }
    };
    
    // Initialize theme on page load
    const savedTheme = localStorage.getItem('theme') || 'light';
    const savedColorTheme = localStorage.getItem('colorTheme') || 'blue';
    
    setTheme(savedTheme);
    window.setColorTheme(savedColorTheme);
})();
