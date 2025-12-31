// ===== LOGIN PAGE FUNCTIONALITY =====
document.addEventListener('DOMContentLoaded', function() {
    // Login page specific functionality
    const loginForm = document.querySelector('.login-card form');
    const loginButton = document.querySelector('.login-card .btn-primary');
    
    if (loginForm && loginButton) {
        // Add loading state to login button
        loginForm.addEventListener('submit', function() {
            const originalText = loginButton.innerHTML;
            loginButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> در حال ورود...';
            loginButton.disabled = true;
            
            // Re-enable button after 5 seconds (in case of error)
            setTimeout(() => {
                loginButton.innerHTML = originalText;
                loginButton.disabled = false;
            }, 5000);
        });
        
        // Add focus effects to input fields
        const inputs = document.querySelectorAll('.login-card .form-control');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('focused');
            });
            
            input.addEventListener('blur', function() {
                if (!this.value) {
                    this.parentElement.classList.remove('focused');
                }
            });
        });
        
        // Add enter key support for form submission
        inputs.forEach(input => {
            input.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    loginForm.submit();
                }
            });
        });
    }
});

// ===== SIDEBAR FUNCTIONALITY =====
document.addEventListener('DOMContentLoaded', function() {
    const sidebarToggle = document.querySelector('.sidebar-toggle');
    const sidebar = document.querySelector('.sidebar');
    
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            sidebar.classList.toggle('expanded');
            
            // اضافه کردن overlay برای موبایل
            if (sidebar.classList.contains('expanded')) {
                const overlay = document.createElement('div');
                overlay.className = 'sidebar-overlay';
                overlay.style.cssText = `
                    position: fixed;
                    top: 0;
                    right: 0;
                    width: 100%;
                    height: 100%;
                    background-color: rgba(0, 0, 0, 0.5);
                    z-index: 999;
                    opacity: 0;
                    transition: opacity 0.3s ease;
                `;
                document.body.appendChild(overlay);
                
                // نمایش overlay با انیمیشن
                setTimeout(() => {
                    overlay.style.opacity = '1';
                }, 10);
                
                // بستن sidebar با کلیک روی overlay
                overlay.addEventListener('click', function() {
                    sidebar.classList.remove('expanded');
                    overlay.style.opacity = '0';
                    setTimeout(() => {
                        if (overlay.parentNode) {
                            overlay.parentNode.removeChild(overlay);
                        }
                    }, 300);
                });
            } else {
                // حذف overlay اگر وجود دارد
                const existingOverlay = document.querySelector('.sidebar-overlay');
                if (existingOverlay) {
                    existingOverlay.style.opacity = '0';
                    setTimeout(() => {
                        if (existingOverlay.parentNode) {
                            existingOverlay.parentNode.removeChild(existingOverlay);
                        }
                    }, 300);
                }
            }
        });
        
        // بستن sidebar با کلیک خارج از آن در موبایل
        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(e.target) && !sidebarToggle.contains(e.target)) {
                    sidebar.classList.remove('expanded');
                    const overlay = document.querySelector('.sidebar-overlay');
                    if (overlay) {
                        overlay.style.opacity = '0';
                        setTimeout(() => {
                            if (overlay.parentNode) {
                                overlay.parentNode.removeChild(overlay);
                            }
                        }, 300);
                    }
                }
            }
        });
        
        // بستن sidebar با تغییر اندازه صفحه
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768) {
                sidebar.classList.remove('expanded');
                const overlay = document.querySelector('.sidebar-overlay');
                if (overlay) {
                    overlay.style.opacity = '0';
                    setTimeout(() => {
                        if (overlay.parentNode) {
                            overlay.parentNode.removeChild(overlay);
                        }
                    }, 300);
                }
            }
        });
    }
    
    // ===== SEARCH FUNCTIONALITY REMOVED =====
    // Automatic search functionality has been removed
    // Search now only works with manual button click
    
    // ===== DEBT FILTER FUNCTIONALITY REMOVED =====
    // Automatic debt filter functionality has been removed
    // Filter now only works with manual selection
});

// ===== MODAL FUNCTIONALITY =====
// General modal functions
function showModal(modalId) {
    console.log('showModal called for:', modalId);

    try {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('show');
            modal.style.display = 'flex';

            // اضافه کردن backdrop
            const backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop';
            backdrop.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background-color: rgba(0, 0, 0, 0.5);
                z-index: 1040;
            `;
            document.body.appendChild(backdrop);

            console.log('Modal shown successfully');
        } else {
            console.error(modalId + ' not found');
            alert('خطا در پیدا کردن modal');
        }
    } catch (error) {
        console.error('Error in showModal:', error);
        alert('خطا در نمایش modal: ' + error.message);
    }
}

function hideModal(modalId) {
    console.log('hideModal called for:', modalId);
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('show');

        // حذف backdrop
        const backdrop = document.querySelector('.modal-backdrop');
        if (backdrop) {
            backdrop.remove();
        }

        console.log('Modal hidden successfully');
    } else {
        // مودال وجود ندارد، خطا نده
        console.log(modalId + ' not found - skipping hide operation');
    }
}

function showPayDebtModal(customerId, customerName, currentDebt) {
    console.log('showPayDebtModal called:', customerId, customerName, currentDebt);
    
    try {
        // تنظیم اطلاعات قبل از نمایش
        const payCustomerId = document.getElementById('pay-customer-id');
        const payCustomerName = document.getElementById('pay-customer-name');
        const payCurrentDebt = document.getElementById('pay-current-debt');
        const paymentAmount = document.getElementById('payment-amount');
        
        if (!payCustomerId || !payCustomerName || !payCurrentDebt || !paymentAmount) {
            console.error('Modal elements not found');
            alert('خطا در پیدا کردن عناصر modal');
            return;
        }
        
        payCustomerId.value = customerId;
        payCustomerName.value = customerName;
        payCurrentDebt.value = currentDebt.toLocaleString('en-US');
        paymentAmount.value = '';
        
        console.log('Modal data set:', {
            id: payCustomerId.value,
            name: payCustomerName.value,
            debt: payCurrentDebt.value
        });
        
        // نمایش مودال
        const modal = document.getElementById('payDebtModal');
        if (modal) {
            modal.classList.add('show');
            modal.style.display = 'flex';
            
            // اضافه کردن backdrop
            const backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop';
            backdrop.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background-color: rgba(0, 0, 0, 0.5);
                z-index: 1040;
            `;
            document.body.appendChild(backdrop);
            
            console.log('Modal shown successfully');
        } else {
            // مودال وجود ندارد، خطا نده
            console.log('payDebtModal not found - skipping show operation');
        }
    } catch (error) {
        console.error('Error in showPayDebtModal:', error);
        alert('خطا در نمایش modal: ' + error.message);
    }
}

// تابع بستن مودال
function hidePayDebtModal() {
    console.log('hidePayDebtModal called');
    const modal = document.getElementById('payDebtModal');
    if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('show');
        
        // حذف backdrop
        const backdrop = document.querySelector('.modal-backdrop');
        if (backdrop) {
            backdrop.remove();
        }
        
        console.log('Modal hidden successfully');
    } else {
        // مودال وجود ندارد، خطا نده
        console.log('payDebtModal not found - skipping hide operation');
    }
}

// ===== PAYMENT FORM HANDLING =====
document.addEventListener('DOMContentLoaded', function() {
    // فرمت کردن مبلغ در حین تایپ
    const paymentInput = document.getElementById('payment-amount');
    if (paymentInput) {
        paymentInput.addEventListener('input', function() {
            let value = this.value.replace(/,/g, '');
            if (!isNaN(value) && value !== '') {
                this.value = parseInt(value).toLocaleString('en-US');
            }
        });
        
        // حذف کاما قبل ارسال فرم
        const paymentForm = paymentInput.closest('form');
        if (paymentForm) {
            paymentForm.addEventListener('submit', function() {
                paymentInput.value = paymentInput.value.replace(/,/g, '');
            });
        }
    }
    
    // اضافه کردن event listener برای دکمه‌های پرداخت با data attributes
    document.addEventListener('click', function(e) {
        // بررسی کلیک روی badge بدهی
        if (e.target.classList.contains('debt-badge') || e.target.closest('.debt-badge')) {
            e.preventDefault();
            e.stopPropagation();
            const badge = e.target.classList.contains('debt-badge') ? e.target : e.target.closest('.debt-badge');
            const customerId = badge.getAttribute('data-customer-id');
            const customerName = badge.getAttribute('data-customer-name');
            const customerDebt = badge.getAttribute('data-customer-debt');
            
            if (customerId && customerName && customerDebt) {
                showPayDebtModal(parseInt(customerId), customerName, parseInt(customerDebt));
            }
        }
        
        // بررسی کلیک روی دکمه پرداخت
        if (e.target.classList.contains('payment-btn') || e.target.closest('.payment-btn')) {
            e.preventDefault();
            e.stopPropagation();
            const button = e.target.classList.contains('payment-btn') ? e.target : e.target.closest('.payment-btn');
            const customerId = button.getAttribute('data-customer-id');
            const customerName = button.getAttribute('data-customer-name');
            const customerDebt = button.getAttribute('data-customer-debt');
            
            if (customerId && customerName && customerDebt) {
                showPayDebtModal(parseInt(customerId), customerName, parseInt(customerDebt));
            }
        }
    });
});

// ===== KEYBOARD SHORTCUTS =====
document.addEventListener('keydown', function(event) {
    // بستن مودال با کلید Escape
    if (event.key === 'Escape') {
        hidePayDebtModal();
        // بستن مودال‌های عمومی
        const visibleModals = document.querySelectorAll('.custom-modal-overlay.show');
        visibleModals.forEach(modal => {
            const modalId = modal.id;
            hideModal(modalId);
        });
    }
});

// ===== UTILITY FUNCTIONS =====
function formatNumber(num) {
    return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

function unformatNumber(str) {
    return str.replace(/,/g, '');
}

// ===== RESPONSIVE HELPERS =====
function isMobile() {
    return window.innerWidth <= 768;
}

function isTablet() {
    return window.innerWidth > 768 && window.innerWidth <= 1024;
}

function isDesktop() {
    return window.innerWidth > 1024;
}

// ===== PERFORMANCE OPTIMIZATIONS =====
// Debounce function for search
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// Throttle function for resize events
function throttle(func, limit) {
    let inThrottle;
    return function() {
        const args = arguments;
        const context = this;
        if (!inThrottle) {
            func.apply(context, args);
            inThrottle = true;
            setTimeout(() => inThrottle = false, limit);
        }
    }
}

// ===== ACCESSIBILITY IMPROVEMENTS =====
document.addEventListener('DOMContentLoaded', function() {
    // اضافه کردن keyboard navigation برای sidebar
    const menuItems = document.querySelectorAll('.menu-item');
    menuItems.forEach(item => {
        item.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                this.click();
            }
        });
    });
    
    // اضافه کردن focus management برای مودال
    const modal = document.getElementById('payDebtModal');
    if (modal) {
        modal.addEventListener('shown', function() {
            const firstInput = modal.querySelector('input');
            if (firstInput) {
                firstInput.focus();
            }
        });
    }
});

// ===== DATE FORMATTER FOR INVOICES =====
document.addEventListener('DOMContentLoaded', function() {
        // تابع فرمت تاریخ برای فاکتورها (استفاده از تابع جدید)
        function formatInvoiceDate(input) {
            formatPersianDate(input);
        }

        // تابع فرمت تاریخ پیشرفته برای ورودی فارسی
        window.formatPersianDate = function(input) {
            let value = input.value;
            
            // اگر خالی است، هیچ کاری نکن
            if (value === '') {
                input.value = '';
                return;
            }

            // اگر قبلاً فرمت شده (دارای / است)، بررسی کن که درست باشد
            if (value.includes('/')) {
                // اگر فرمت YYYY/MM/DD است، آن را نگه دار
                if (value.match(/^\d{4}\/\d{2}\/\d{2}$/)) {
                    input.value = value;
                    return;
                }
                // اگر فرمت DD/MM/YYYY است، به YYYY/MM/DD تبدیل کن
                if (value.match(/^\d{2}\/\d{2}\/\d{4}$/)) {
                    let parts = value.split('/');
                    let day = parts[0];
                    let month = parts[1];
                    let year = parts[2];
                    input.value = year + '/' + month + '/' + day;
                    return;
                }
            }

            // حذف همه کاراکترهای غیرعددی
            let numericValue = value.replace(/\D/g, '');
            
            // اگر طول کمتر از 8 است، فقط عدد نمایش بده
            if (numericValue.length < 8) {
                input.value = numericValue;
                return;
            }

            // اگر طول 8 است، فرمت کن
            if (numericValue.length === 8) {
                // بررسی کن که آیا سال 4 رقمی در ابتدا است یا نه
                let year = numericValue.slice(0, 4);
                let month = numericValue.slice(4, 6);
                let day = numericValue.slice(6, 8);
                
                // اگر سال منطقی است (1300-1500 برای شمسی)
                if (parseInt(year) >= 1300 && parseInt(year) <= 1500) {
                    // فرمت: YYYYMMDD -> YYYY/MM/DD
                    input.value = year + '/' + month + '/' + day;
                } else {
                    // فرمت: DDMMYYYY -> YYYY/MM/DD
                    let dayPart = numericValue.slice(0, 2);
                    let monthPart = numericValue.slice(2, 4);
                    let yearPart = numericValue.slice(4, 8);
                    input.value = yearPart + '/' + monthPart + '/' + dayPart;
                }
            }
            
            // اگر طول بیشتر از 8 است، فقط 8 رقم اول را بگیر
            if (numericValue.length > 8) {
                numericValue = numericValue.slice(0, 8);
                // دوباره فرمت کن
                let year = numericValue.slice(0, 4);
                let month = numericValue.slice(4, 6);
                let day = numericValue.slice(6, 8);
                
                if (parseInt(year) >= 1300 && parseInt(year) <= 1500) {
                    input.value = year + '/' + month + '/' + day;
                } else {
                    let dayPart = numericValue.slice(0, 2);
                    let monthPart = numericValue.slice(2, 4);
                    let yearPart = numericValue.slice(4, 8);
                    input.value = yearPart + '/' + monthPart + '/' + dayPart;
                }
            }
        }

        // اعمال فرمت روی تمام inputهای تاریخ (به جز تاریخ خرید که خودکار است)
        const dateInputs = document.querySelectorAll('input.date-picker');

        dateInputs.forEach(input => {
            // همه فیلدهای تاریخ باید فرمت خودکار دریافت کنند

            // اضافه کردن event listener برای فرمت خودکار
            input.addEventListener('input', function() {
                formatPersianDate(this);
            });

            // اضافه کردن event listener برای paste
            input.addEventListener('paste', function() {
                setTimeout(() => {
                    formatPersianDate(this);
                }, 10);
            });

            // اضافه کردن event listener برای keyup برای فرمت لحظه‌ای
            input.addEventListener('keyup', function() {
                formatPersianDate(this);
            });

            // فرمت اولیه اگر مقدار داشته باشد
            if (input.value) {
                formatPersianDate(input);
            }
        });

        // تاریخ خرید از PHP به صورت خودکار تنظیم می‌شود (شمسی)
        // نیازی به تنظیم دستی نیست

        // مدیریت نمایش فیلدهای باطری فرسوده - حذف شده (در dashboard.php تعریف شده)

        // مخفی کردن تمام بخش‌های پرداخت در ابتدا
        const paymentSections = document.querySelectorAll('.payment-section');
        paymentSections.forEach(section => {
            section.style.display = 'none';
        });

        // مدیریت فیلدهای مبلغ (مبلغ کل و تخفیف)
        const priceInputs = document.querySelectorAll('input.price-format');
        
        priceInputs.forEach(input => {
            // تنظیم placeholder
            input.setAttribute('placeholder', '0');
            
            // مدیریت focus و blur
            input.addEventListener('focus', function() {
                if (this.value === '0') {
                    this.value = '';
                }
            });
            
            input.addEventListener('blur', function() {
                if (this.value === '' || this.value === '0') {
                    this.value = '0';
                }
            });
            
            // فرمت کردن با کاما
            input.addEventListener('input', function() {
                let value = this.value.replace(/,/g, '');
                
                // اگر خالی است، 0 بگذار
                if (value === '') {
                    this.value = '0';
                    return;
                }
                
                // اگر فقط 0 است، نگه دار
                if (value === '0') {
                    this.value = '0';
                    return;
                }
                
                // فرمت با کاما
                if (!isNaN(value) && value !== '') {
                    this.value = parseInt(value).toLocaleString('en-US');
                }
            });
            
            // مدیریت paste
            input.addEventListener('paste', function() {
                setTimeout(() => {
                    let value = this.value.replace(/,/g, '');
                    if (!isNaN(value) && value !== '') {
                        this.value = parseInt(value).toLocaleString('en-US');
                    }
                }, 10);
            });
        });

    // تابع کمکی برای تبدیل تاریخ به فرمت استاندارد
    function convertToStandardDate(dateStr) {
        if (!dateStr) return '';

        // اگر فرمت yyyy/mm/dd باشد، برگردان
        if (dateStr.match(/^\d{4}\/\d{2}\/\d{2}$/)) {
            return dateStr;
        }

        // اگر فرمت dd/mm/yyyy باشد، به yyyy/mm/dd تبدیل کن
        if (dateStr.match(/^\d{2}\/\d{2}\/\d{4}$/)) {
            let parts = dateStr.split('/');
            return parts[2] + '/' + parts[1] + '/' + parts[0];
        }

        return dateStr;
    }

        // اضافه کردن تابع به window برای استفاده در PHP
        window.convertToStandardDate = convertToStandardDate;

        // تابع مدیریت نمایش بخش‌های پرداخت
        window.togglePaymentSection = function(sectionId, button) {
            const section = document.getElementById(sectionId);
            if (!section) return;

            // اگر بخش در حال نمایش است، مخفی کن
            if (section.style.display === 'block') {
                section.style.display = 'none';
                button.classList.remove('active');
            } else {
                // اگر بخش مخفی است، نمایش بده
                section.style.display = 'block';
                button.classList.add('active');
            }
        };


        // تابع محاسبه مبلغ بدهی (نسیه)
        window.calculateCreditAmount = function() {
            // دریافت مبلغ کل
            const totalAmountInput = document.querySelector('input[name="total_amount"]');
            const totalAmount = parseFloat(totalAmountInput ? totalAmountInput.value.replace(/,/g, '') : 0) || 0;

            // دریافت تخفیف
            const discountInput = document.querySelector('input[name="discount_amount"]');
            const discount = parseFloat(discountInput ? discountInput.value.replace(/,/g, '') : 0) || 0;

            // دریافت پرداخت نقدی
            const cashInput = document.querySelector('input[name="payment_cash"]');
            const cash = parseFloat(cashInput ? cashInput.value.replace(/,/g, '') : 0) || 0;

            // دریافت پرداخت کارت
            const cardInput = document.querySelector('input[name="payment_card"]');
            const card = parseFloat(cardInput ? cardInput.value.replace(/,/g, '') : 0) || 0;

            // محاسبه مجموع چک‌ها
            let checkTotal = 0;
            const checkAmountInputs = document.querySelectorAll('input[name*="check_"][name*="_amount"]');
            checkAmountInputs.forEach(input => {
                const amount = parseFloat(input.value.replace(/,/g, '') || 0);
                checkTotal += amount;
            });

            // محاسبه مبلغ بدهی
            const creditAmount = totalAmount - discount - cash - card - checkTotal;
            
            // نمایش در فیلد نسیه
            const creditInput = document.querySelector('input[name="payment_credit"]');
            if (creditInput) {
                creditInput.value = creditAmount > 0 ? creditAmount.toLocaleString('en-US') : '0';
            }

            // به‌روزرسانی نمایش مبلغ نهایی
            updateFinalAmount();
        }

        // تابع به‌روزرسانی مبلغ نهایی
        function updateFinalAmount() {
            const totalAmountInput = document.querySelector('input[name="total_amount"]');
            const discountInput = document.querySelector('input[name="discount_amount"]');
            const cashInput = document.querySelector('input[name="payment_cash"]');
            const cardInput = document.querySelector('input[name="payment_card"]');
            
            const totalAmount = parseFloat(totalAmountInput ? totalAmountInput.value.replace(/,/g, '') : 0) || 0;
            const discount = parseFloat(discountInput ? discountInput.value.replace(/,/g, '') : 0) || 0;
            const cash = parseFloat(cashInput ? cashInput.value.replace(/,/g, '') : 0) || 0;
            const card = parseFloat(cardInput ? cardInput.value.replace(/,/g, '') : 0) || 0;
            
            // محاسبه مجموع چک‌ها
            let checkTotal = 0;
            const checkAmountInputs = document.querySelectorAll('input[name*="check_"][name*="_amount"]');
            checkAmountInputs.forEach(input => {
                const amount = parseFloat(input.value.replace(/,/g, '') || 0);
                checkTotal += amount;
            });
            
            const finalAmount = totalAmount - discount;
            const totalPaid = cash + card + checkTotal;
            const remaining = finalAmount - totalPaid;

            // پیدا کردن تمام عناصر مبلغ نهایی
            const finalAmountElements = document.querySelectorAll('[id$="-final-amount"]');
            finalAmountElements.forEach(element => {
                element.textContent = finalAmount.toLocaleString('en-US') + ' ریال';
            });
            
            // پیدا کردن تمام عناصر مجموع پرداختی
            const totalPaidElements = document.querySelectorAll('[id$="-total-paid"]');
            totalPaidElements.forEach(element => {
                element.textContent = totalPaid.toLocaleString('en-US') + ' ریال';
            });
            
            // پیدا کردن تمام عناصر مانده
            const remainingElements = document.querySelectorAll('[id$="-remaining-amount"]');
            remainingElements.forEach(element => {
                element.textContent = remaining.toLocaleString('en-US') + ' ریال';
            });
        }

        // اضافه کردن event listener به تمام فیلدهای مبلغ
        function addAmountCalculationListeners() {
            const amountInputs = document.querySelectorAll('input[name="total_amount"], input[name="discount_amount"], input[name="payment_cash"], input[name="payment_card"]');
            
            amountInputs.forEach(input => {
                input.addEventListener('input', function() {
                    // فرمت کردن مبلغ
                    let value = this.value.replace(/,/g, '');
                    if (value === '') {
                        this.value = '0';
                    } else if (!isNaN(value) && value !== '0') {
                        this.value = parseInt(value).toLocaleString('en-US');
                    }
                    
                    // محاسبه مبلغ بدهی
                    calculateCreditAmount();
                });
            });

            // اضافه کردن listener به فیلدهای چک
            document.addEventListener('input', function(e) {
                if (e.target.name && e.target.name.includes('check_') && e.target.name.includes('_amount')) {
                    // فرمت کردن مبلغ چک
                    let value = e.target.value.replace(/,/g, '');
                    if (value === '') {
                        e.target.value = '0';
                    } else if (!isNaN(value) && value !== '0') {
                        e.target.value = parseInt(value).toLocaleString('en-US');
                    }
                    
                    // محاسبه مبلغ بدهی
                    calculateCreditAmount();
                }
            });
        }

        // اجرای محاسبات اولیه
        addAmountCalculationListeners();
        calculateCreditAmount();
        
        // مخفی کردن فیلدهای باطری فرسوده در ابتدا برای تمام فرم‌ها
        const usedBatteryAmpGroups = document.querySelectorAll('[id$="-battery-amp-group"]');
        const usedBatteryTypeGroups = document.querySelectorAll('[id$="-battery-type-group"]');
        const usedBatteryDescGroups = document.querySelectorAll('[id$="-battery-desc-group"]');
        
        usedBatteryAmpGroups.forEach(group => group.style.display = 'none');
        usedBatteryTypeGroups.forEach(group => group.style.display = 'none');
        usedBatteryDescGroups.forEach(group => group.style.display = 'none');
        
        // اضافه کردن event listener برای radio button های باطری فرسوده - حذف شده (در dashboard.php تعریف شده)
        
        // پاک کردن alert های قدیمی
        const notificationArea = document.getElementById('notification-area');
        if (notificationArea) {
            notificationArea.innerHTML = '';
        }
    });

    // تابع اعتبارسنجی فرم
    function validateForm(form) {
        // پاک کردن پیام‌های خطای قبلی
        const invalidFeedbacks = form.querySelectorAll('.invalid-feedback');
        invalidFeedbacks.forEach(feedback => {
            feedback.classList.remove('show');
        });

        const inputs = form.querySelectorAll('input[required]');
        let isValid = true;

        inputs.forEach(input => {
            if (!input.value.trim()) {
                const feedback = input.nextElementSibling;
                if (feedback && feedback.classList.contains('invalid-feedback')) {
                    feedback.classList.add('show');
                }
                isValid = false;
            }
        });

        // همیشه اجازه ارسال فرم را بده
        return true;
    }

// ===== GLOBAL FUNCTIONS (OUTSIDE DOMContentLoaded) =====
// تابع افزودن فیلد چک جدید
window.addCheckField = function(type) {
    const container = document.getElementById(type + '-check-container');
    if (!container) return;

    const checkCount = container.children.length + 1;
    const checkHtml = `
        <div class="check-field mb-3 p-3 border rounded">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6>چک ${checkCount}</h6>
                <button type="button" class="btn btn-sm btn-danger" onclick="removeCheckField(this)">حذف</button>
            </div>
            <div class="row">
                <div class="col-md-6 form-group">
                    <label>مبلغ چک (ریال)</label>
                    <input type="text" name="check_${checkCount}_amount" class="form-control price-format" value="0">
                </div>
                <div class="col-md-6 form-group">
                    <label>نام بانک</label>
                    <input type="text" name="check_${checkCount}_bank_name" class="form-control">
                </div>
                <div class="col-md-6 form-group">
                    <label>کد شعبه</label>
                    <input type="text" name="check_${checkCount}_branch_code" class="form-control">
                </div>
                <div class="col-md-6 form-group">
                    <label>تاریخ دریافت</label>
                    <input type="text" name="check_${checkCount}_received_date" class="form-control date-picker" placeholder="سال/ماه/روز">
                </div>
                <div class="col-md-6 form-group">
                    <label>تاریخ سررسید</label>
                    <input type="text" name="check_${checkCount}_due_date" class="form-control date-picker" placeholder="سال/ماه/روز">
                </div>
                <div class="col-md-6 form-group">
                    <label>شماره سریال چک</label>
                    <input type="text" name="check_${checkCount}_serial_number" class="form-control">
                </div>
                <div class="col-md-6 form-group">
                    <label>کد صیادی</label>
                    <input type="text" name="check_${checkCount}_sayadi_id" class="form-control">
                </div>
                <div class="col-md-6 form-group">
                    <label>شماره حساب</label>
                    <input type="text" name="check_${checkCount}_account_number" class="form-control">
                </div>
            </div>
        </div>
    `;
    
    container.insertAdjacentHTML('beforeend', checkHtml);
    
    // اعمال فرمت مبلغ روی فیلد جدید
    const newPriceInput = container.querySelector(`input[name="check_${checkCount}_amount"]`);
    if (newPriceInput) {
        newPriceInput.addEventListener('input', function() {
            let value = this.value.replace(/,/g, '');
            if (value === '') {
                this.value = '0';
                return;
            }
            if (value === '0') {
                this.value = '0';
                return;
            }
            if (!isNaN(value) && value !== '') {
                this.value = parseInt(value).toLocaleString('en-US');
            }
            
            // محاسبه مبلغ بدهی
            if (typeof calculateCreditAmount === 'function') {
                calculateCreditAmount();
            }
        });
    }

    // اعمال فرمت تاریخ روی فیلدهای تاریخ چک جدید
    const newDateInputs = container.querySelectorAll('input.date-picker');
    newDateInputs.forEach(input => {
        input.addEventListener('input', function() {
            if (typeof formatPersianDate === 'function') {
                formatPersianDate(this);
            }
        });
        input.addEventListener('paste', function() {
            setTimeout(() => {
                if (typeof formatPersianDate === 'function') {
                    formatPersianDate(this);
                }
            }, 10);
        });
        input.addEventListener('keyup', function() {
            if (typeof formatPersianDate === 'function') {
                formatPersianDate(this);
            }
        });
    });
};

// تابع حذف فیلد چک
window.removeCheckField = function(button) {
    button.closest('.check-field').remove();
    // محاسبه مجدد مبلغ بدهی
    if (typeof calculateCreditAmount === 'function') {
        calculateCreditAmount();
    }
};

// تابع تست برای بررسی فرمت تاریخ
window.testDateFormatting = function() {
    console.log('Testing date formatting...');
    
    // تست موارد مختلف
    const testCases = [
        '1382/03/05',  // باید 1382/03/05 بماند
        '07081404',    // باید 1404/07/08 شود
        '05031404',    // باید 1404/03/05 شود
        '13820305',    // باید 1382/03/05 شود
        '05/03/1404',  // باید 1404/03/05 شود
        '1404/07/08'   // باید 1404/07/08 بماند
    ];
    
    testCases.forEach(testCase => {
        // ایجاد یک input موقت برای تست
        const tempInput = document.createElement('input');
        tempInput.value = testCase;
        formatPersianDate(tempInput);
        console.log(`Input: ${testCase} -> Output: ${tempInput.value}`);
    });
};

// ===== REFERRERS PAGE FUNCTIONALITY =====
// تابع نمایش مشتریان معرفی شده
function viewReferredCustomers(referrerId, referrerName) {
    // نمایش لودینگ
    document.querySelector('.loading-overlay').classList.add('show');
    
    // درخواست AJAX برای دریافت مشتریان معرفی شده
    fetch('ajax/get_referred_customers.php?id=' + referrerId)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // به‌روزرسانی اطلاعات مودال
                document.getElementById('referred-modal-name').textContent = referrerName;
                document.getElementById('referred-modal-code').textContent = data.referrer.referral_code;
                document.getElementById('referred-modal-count').textContent = data.customers.length + ' مشتری معرفی شده';
                
                // به‌روزرسانی لیست مشتریان
                const container = document.getElementById('referred-customers-container');
                
                if (data.customers.length === 0) {
                    container.innerHTML = `
                        <div class="alert alert-info text-center">
                            <i class="fas fa-info-circle ml-2"></i>
                            هیچ مشتری معرفی شده‌ای یافت نشد.
                        </div>
                    `;
                } else {
                    let tableHtml = `
                        <div class="table-container">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>نام مشتری</th>
                                        <th>شماره تماس</th>
                                        <th>تاریخ خرید</th>
                                    </tr>
                                </thead>
                                <tbody>
                    `;
                    
                    data.customers.forEach((customer, index) => {
                        tableHtml += `
                            <tr>
                                <td>${index + 1}</td>
                                <td>${customer.name}</td>
                                <td>${customer.phone}</td>
                                <td>${customer.purchase_date}</td>
                            </tr>
                        `;
                    });
                    
                    tableHtml += `
                                </tbody>
                            </table>
                        </div>
                    `;
                    
                    container.innerHTML = tableHtml;
                }
                
                // نمایش مودال
                showModal('referred-customers-modal');
            } else {
                alert('خطا در دریافت اطلاعات: ' + data.message);
            }
            
            // مخفی کردن لودینگ
            document.querySelector('.loading-overlay').classList.remove('show');
        })
        .catch(error => {
            alert('خطا در ارتباط با سرور: ' + error.message);
            document.querySelector('.loading-overlay').classList.remove('show');
        });
}

// ===== REFERRERS PAGE - DELETE FUNCTIONALITY =====
// تابع تأیید حذف معرف
function confirmDeleteReferrer(referrerId, referrerName) {
    if (confirm('آیا از حذف معرف "' + referrerName + '" اطمینان دارید؟')) {
        const deleteForm = document.getElementById('delete-referrer-form');
        const deleteInput = document.getElementById('delete-referrer-id');

        if (deleteForm && deleteInput) {
            deleteInput.value = referrerId;
            deleteForm.submit();
        } else {
            console.error('عناصر فرم حذف یافت نشدند:', { deleteForm, deleteInput });
            alert('خطا: عناصر فرم حذف یافت نشدند.');
        }
    }
}

// اطمینان از اینکه DOM آماده است
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded, delete form elements:', {
        form: document.getElementById('delete-referrer-form'),
        input: document.getElementById('delete-referrer-id')
    });

    // اضافه کردن event listener برای دکمه‌های حذف
    document.querySelectorAll('.delete-referrer-btn').forEach(button => {
        button.addEventListener('click', function() {
            const referrerId = parseInt(this.getAttribute('data-referrer-id'));
            const referrerName = this.getAttribute('data-referrer-name');
            confirmDeleteReferrer(referrerId, referrerName);
        });
    });
    
    // اضافه کردن event listener برای دکمه‌های تسویه
    document.querySelectorAll('.settlement-btn').forEach(button => {
        button.addEventListener('click', function() {
            const referrerId = parseInt(this.getAttribute('data-referrer-id'));
            const referrerName = this.getAttribute('data-referrer-name');
            confirmSettlementReferrer(referrerId, referrerName);
        });
    });
});

// تابع تأیید تسویه معرف
function confirmSettlementReferrer(referrerId, referrerName) {
    if (confirm('آیا از تسویه معرف "' + referrerName + '" اطمینان دارید؟')) {
        const settlementForm = document.getElementById('settlement-referrer-form');
        const settlementInput = document.getElementById('settlement-referrer-id');

        if (settlementForm && settlementInput) {
            settlementInput.value = referrerId;
            settlementForm.submit();
        } else {
            console.error('عناصر فرم تسویه یافت نشدند:', { settlementForm, settlementInput });
            alert('خطا: عناصر فرم تسویه یافت نشدند.');
        }
    }
}