/**
 * Mobile Menu JavaScript
 * Standalone JavaScript for mobile menu functionality
 * Completely separate from desktop menu logic
 */

(function() {
    'use strict';

    // Elements
    const menuToggle = document.getElementById('mobileMenuToggle');
    const menuClose = document.getElementById('mobileMenuClose');
    const menu = document.getElementById('mobileMenu');
    const overlay = document.getElementById('mobileMenuOverlay');

    // Check if elements exist (mobile menu is only rendered on mobile)
    if (!menuToggle || !menuClose || !menu || !overlay) {
        return;
    }

    // Open menu function
    function openMenu() {
        menu.classList.add('open');
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden'; // Prevent body scroll
    }

    // Close menu function
    function closeMenu() {
        menu.classList.remove('open');
        overlay.classList.remove('active');
        document.body.style.overflow = ''; // Restore body scroll
    }

    // Toggle menu
    function toggleMenu() {
        if (menu.classList.contains('open')) {
            closeMenu();
        } else {
            openMenu();
        }
    }

    // Event Listeners
    // Toggle button click
    menuToggle.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        toggleMenu();
    });

    // Close button click
    menuClose.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        closeMenu();
    });

    // Overlay click
    overlay.addEventListener('click', function() {
        closeMenu();
    });

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && menu.classList.contains('open')) {
            closeMenu();
        }
    });

    // Close menu when clicking outside (on menu item clicks)
    const menuItems = document.querySelectorAll('.mobile-menu-item');
    menuItems.forEach(function(item) {
        item.addEventListener('click', function() {
            // Delay close to allow navigation
            setTimeout(function() {
                closeMenu();
            }, 200);
        });
    });

    // Prevent menu click from bubbling to overlay
    menu.addEventListener('click', function(e) {
        e.stopPropagation();
    });

    // Handle window resize
    let resizeTimer;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function() {
            // Close menu when resizing to desktop
            if (window.innerWidth > 768 && menu.classList.contains('open')) {
                closeMenu();
            }
        }, 250);
    });

    // Accessibility: Focus trap when menu is open
    const focusableElements = menu.querySelectorAll(
        'a, button, [tabindex]:not([tabindex="-1"])'
    );
    const firstFocusable = focusableElements[0];
    const lastFocusable = focusableElements[focusableElements.length - 1];

    menu.addEventListener('keydown', function(e) {
        if (e.key === 'Tab' && menu.classList.contains('open')) {
            if (e.shiftKey) {
                // Shift + Tab
                if (document.activeElement === firstFocusable) {
                    e.preventDefault();
                    lastFocusable.focus();
                }
            } else {
                // Tab
                if (document.activeElement === lastFocusable) {
                    e.preventDefault();
                    firstFocusable.focus();
                }
            }
        }
    });

    // Log initialization
    console.log('Mobile Menu: Initialized successfully');
})();
