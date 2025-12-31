<?php
// Mobile Menu HTML Structure
// This file is included in Manager pages for mobile navigation

// Calculate base path relative to Manager directory
$basePath = dirname(__DIR__);
$relativePath = str_replace(dirname(dirname(__DIR__)), '', $basePath);
$baseUrl = rtrim($relativePath, '/\\') . '/';
?>

<!-- Mobile Menu Overlay -->
<div class="mobile-menu-overlay" id="mobileMenuOverlay"></div>

<!-- Mobile Menu Toggle Button -->
<button class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Toggle Menu">
    ☰
</button>

<!-- Mobile Menu Sidebar -->
<nav class="mobile-menu" id="mobileMenu">
    <div class="mobile-menu-header">
        <div class="mobile-menu-brand">
            <h3>سیستم مشتریان</h3>
            <p>پنل مدیر - نسخه 1.9</p>
        </div>
        <button class="mobile-menu-close" id="mobileMenuClose" aria-label="Close Menu">
            ×
        </button>
    </div>
    
    <ul class="mobile-menu-list">
        <li>
            <a href="/Manager/manager/commission.php" class="mobile-menu-item">
                <i class="fa-solid fa-calculator mobile-menu-icon"></i>
                <span class="mobile-menu-text">محاسبه سود</span>
            </a>
        </li>
        <li>
            <a href="/Manager/manager/referrers_manager.php" class="mobile-menu-item">
                <i class="fa-solid fa-handshake mobile-menu-icon"></i>
                <span class="mobile-menu-text">معرف‌های من</span>
            </a>
        </li>
        <li>
            <a href="/logout.php" class="mobile-menu-item">
                <i class="fa-solid fa-right-from-bracket mobile-menu-icon"></i>
                <span class="mobile-menu-text">خروج</span>
            </a>
        </li>
    </ul>
    
    <div class="mobile-menu-footer">
        <p class="mobile-menu-version">نسخه 1.0.0</p>
    </div>
</nav>
