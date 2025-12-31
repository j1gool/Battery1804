/**
 * سیستم مدیریت تب‌های گزارش‌گیری
 */
class ReportsTabNavigation {
    constructor() {
        this.currentTab = 'recent';
        this.chartInstance = null;
        this.init();
    }

    init() {
        // راه‌اندازی event listener ها
        this.setupTabListeners();
        
        // بارگذاری محتوای اولیه
        this.loadContent('recent');
    }

    setupTabListeners() {
        const tabs = document.querySelectorAll('.tab');
        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                const section = tab.getAttribute('data-section');
                this.switchTab(section);
            });
        });
    }

    switchTab(section) {
        // حذف کلاس active از همه تب‌ها
        document.querySelectorAll('.tab').forEach(tab => {
            tab.classList.remove('active');
        });
        
        // اضافه کردن کلاس active به تب انتخاب شده
        document.querySelector(`[data-section="${section}"]`).classList.add('active');
        
        // بارگذاری محتوا
        this.loadContent(section);
    }

    async loadContent(section) {
        const contentDiv = document.getElementById('reports-content');
        
        // نمایش loading
        contentDiv.innerHTML = `
            <div class="loading-container">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">در حال بارگذاری...</span>
                </div>
                <p class="mt-2">در حال بارگذاری گزارش...</p>
            </div>
        `;

        try {
            const response = await fetch(`/Manager/admin/ajax/get_reports.php?type=${section}`);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const data = await response.json();
            
            if (data.success) {
                contentDiv.innerHTML = data.html;
                
                // اگر نمودار مالی است، نمودار را ایجاد کن
                if (section === 'finance' && data.chartData) {
                    this.createFinanceChart(data.chartData);
                }
                
                // راه‌اندازی event listener های جدید
                this.setupContentListeners(section);
                
            } else {
                contentDiv.innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        خطا در بارگذاری گزارش: ${data.message}
                    </div>
                `;
            }
            
        } catch (error) {
            console.error('Error loading content:', error);
            contentDiv.innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    خطا در بارگذاری گزارش: ${error.message}
                </div>
            `;
        }
    }

    setupContentListeners(section) {
        // فیلترهای زمانی
        const timeFilters = document.querySelectorAll('.time-filter');
        timeFilters.forEach(filter => {
            filter.addEventListener('change', () => {
                this.loadContent(section);
            });
        });
        
        // دکمه‌های اکشن
        const actionButtons = document.querySelectorAll('.action-btn');
        actionButtons.forEach(btn => {
            btn.addEventListener('click', (e) => {
                const action = btn.getAttribute('data-action');
                const id = btn.getAttribute('data-id');
                this.handleAction(action, id);
            });
        });
    }

    createFinanceChart(chartData) {
        // حذف نمودار قبلی اگر وجود دارد
        if (this.chartInstance) {
            this.chartInstance.destroy();
        }
        
        const ctx = document.getElementById('financeChart');
        if (!ctx) return;
        
        this.chartInstance = new Chart(ctx, {
            type: 'line',
            data: {
                labels: chartData.labels,
                datasets: [{
                    label: 'گردش مالی (تومان)',
                    data: chartData.data,
                    borderColor: '#004e9b',
                    backgroundColor: 'rgba(0, 78, 155, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        labels: {
                            font: {
                                family: 'Vazir, sans-serif'
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return value.toLocaleString('fa-IR') + ' تومان';
                            },
                            font: {
                                family: 'Vazir, sans-serif'
                            }
                        }
                    },
                    x: {
                        ticks: {
                            font: {
                                family: 'Vazir, sans-serif'
                            }
                        }
                    }
                }
            }
        });
    }

    handleAction(action, id) {
        switch (action) {
            case 'view_details':
                this.viewDetails(id);
                break;
            case 'export_pdf':
                this.exportPDF(id);
                break;
            case 'export_excel':
                this.exportExcel(id);
                break;
        }
    }

    viewDetails(id) {
        // نمایش جزئیات آیتم
        this.showAlert('info', `نمایش جزئیات آیتم ${id}`);
    }

    exportPDF(id) {
        // صادرات PDF
        this.showAlert('success', 'گزارش PDF در حال تولید است...');
    }

    exportExcel(id) {
        // صادرات Excel
        this.showAlert('success', 'گزارش Excel در حال تولید است...');
    }

    showAlert(type, message) {
        const alertHtml = `
            <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'danger' ? 'exclamation-triangle' : 'info-circle'}"></i>
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;
        
        // اضافه کردن alert به بالای صفحه
        const contentDiv = document.getElementById('reports-content');
        contentDiv.insertAdjacentHTML('afterbegin', alertHtml);
        
        // حذف خودکار بعد از 5 ثانیه
        setTimeout(() => {
            const alert = document.querySelector('.alert');
            if (alert) {
                alert.remove();
            }
        }, 5000);
    }
}

// تابع سراسری برای تغییر تب
function ReportTab(tab) {
    if (window.reportsTabNav) {
        window.reportsTabNav.switchTab(tab);
    }
}

// راه‌اندازی سیستم
document.addEventListener('DOMContentLoaded', function() {
    window.reportsTabNav = new ReportsTabNavigation();
});
