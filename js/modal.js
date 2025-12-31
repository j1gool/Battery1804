/**
 * مودال عمومی آبی-سفید مدرن
 * سیستم مدیریت مشتری - باطری سیار 1804
 */

class ModalManager {
    constructor() {
        this.activeModals = new Set();
        this.init();
    }

    init() {
        // اضافه کردن event listener برای دکمه‌های بستن
        document.addEventListener('click', (e) => {
            if (e.target.classList.contains('modal-close')) {
                const modal = e.target.closest('.modal-overlay');
                if (modal) {
                    this.closeModal(modal.id);
                }
            }
            
            // بستن مودال با کلیک روی overlay
            if (e.target.classList.contains('modal-overlay')) {
                this.closeModal(e.target.id);
            }
        });

        // بستن مودال با کلید Escape
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.activeModals.size > 0) {
                const lastModal = Array.from(this.activeModals).pop();
                this.closeModal(lastModal);
            }
        });
    }

    /**
     * باز کردن مودال
     * @param {string} id شناسه مودال
     * @param {Object} options گزینه‌های اضافی
     */
    openModal(id, options = {}) {
        const modal = document.getElementById(id);
        if (!modal) {
            console.error(`Modal with id "${id}" not found`);
            return;
        }

        // تنظیمات پیش‌فرض
        const defaultOptions = {
            backdrop: true,
            keyboard: true,
            focus: true,
            ...options
        };

        // اضافه کردن کلاس active
        modal.classList.add('active');
        this.activeModals.add(id);

        // اضافه کردن کلاس به body برای جلوگیری از scroll
        document.body.style.overflow = 'hidden';

        // فوکوس روی اولین input
        if (defaultOptions.focus) {
            setTimeout(() => {
                const firstInput = modal.querySelector('.modal-input');
                if (firstInput) {
                    firstInput.focus();
                }
            }, 100);
        }

        // اجرای callback
        if (options.onOpen) {
            options.onOpen(modal);
        }

        // dispatch event
        modal.dispatchEvent(new CustomEvent('modal:open', { detail: { id, options } }));
    }

    /**
     * بستن مودال
     * @param {string} id شناسه مودال
     */
    closeModal(id) {
        const modal = document.getElementById(id);
        if (!modal) {
            console.error(`Modal with id "${id}" not found`);
            return;
        }

        // حذف کلاس active
        modal.classList.remove('active');
        this.activeModals.delete(id);

        // بازگرداندن scroll به body
        if (this.activeModals.size === 0) {
            document.body.style.overflow = '';
        }

        // dispatch event
        modal.dispatchEvent(new CustomEvent('modal:close', { detail: { id } }));
    }

    /**
     * بستن تمام مودال‌ها
     */
    closeAllModals() {
        this.activeModals.forEach(id => {
            this.closeModal(id);
        });
    }

    /**
     * بررسی وضعیت مودال
     * @param {string} id شناسه مودال
     * @returns {boolean} آیا مودال باز است یا نه
     */
    isModalOpen(id) {
        return this.activeModals.has(id);
    }

    /**
     * ایجاد مودال جدید
     * @param {Object} config تنظیمات مودال
     * @returns {string} شناسه مودال ایجاد شده
     */
    createModal(config) {
        const {
            id = 'modal-' + Date.now(),
            title = 'مودال',
            content = '',
            type = 'default',
            footer = true
        } = config;

        const modalHtml = `
            <div class="modal-overlay ${type}" id="${id}">
                <div class="modal-container">
                    <div class="modal-header">
                        <span class="modal-title">
                            <i class="fas fa-window-maximize"></i>
                            ${title}
                        </span>
                        <button class="modal-close">&times;</button>
                    </div>
                    <div class="modal-body">
                        ${content}
                    </div>
                    ${footer ? `
                        <div class="modal-footer">
                            <div class="modal-info">سیستم مدیریت مشتری - باطری سیار 1804</div>
                            <div class="modal-actions">
                                <button class="modal-btn modal-btn-secondary" onclick="modalManager.closeModal('${id}')">
                                    <i class="fas fa-times"></i> انصراف
                                </button>
                            </div>
                        </div>
                    ` : ''}
                </div>
            </div>
        `;

        // اضافه کردن به DOM
        document.body.insertAdjacentHTML('beforeend', modalHtml);

        return id;
    }

    /**
     * حذف مودال
     * @param {string} id شناسه مودال
     */
    removeModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            this.closeModal(id);
            modal.remove();
        }
    }

    /**
     * نمایش پیام موفقیت
     * @param {string} message پیام
     * @param {string} title عنوان
     */
    showSuccess(message, title = 'موفقیت') {
        const id = this.createModal({
            title: title,
            content: `
                <div style="text-align: center; padding: 20px;">
                    <i class="fas fa-check-circle" style="font-size: 3rem; color: #28a745; margin-bottom: 15px;"></i>
                    <p style="font-size: 1.1rem; color: #333;">${message}</p>
                </div>
            `,
            type: 'modal-success',
            footer: false
        });

        this.openModal(id);

        // بستن خودکار بعد از 3 ثانیه
        setTimeout(() => {
            this.closeModal(id);
            setTimeout(() => this.removeModal(id), 300);
        }, 3000);
    }

    /**
     * نمایش پیام خطا
     * @param {string} message پیام
     * @param {string} title عنوان
     */
    showError(message, title = 'خطا') {
        const id = this.createModal({
            title: title,
            content: `
                <div style="text-align: center; padding: 20px;">
                    <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: #dc3545; margin-bottom: 15px;"></i>
                    <p style="font-size: 1.1rem; color: #333;">${message}</p>
                </div>
            `,
            type: 'modal-danger',
            footer: false
        });

        this.openModal(id);
    }

    /**
     * نمایش پیام هشدار
     * @param {string} message پیام
     * @param {string} title عنوان
     */
    showWarning(message, title = 'هشدار') {
        const id = this.createModal({
            title: title,
            content: `
                <div style="text-align: center; padding: 20px;">
                    <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #ffc107; margin-bottom: 15px;"></i>
                    <p style="font-size: 1.1rem; color: #333;">${message}</p>
                </div>
            `,
            type: 'modal-warning',
            footer: false
        });

        this.openModal(id);
    }

    /**
     * نمایش مودال تأیید با Promise
     * @param {string} message پیام تأیید
     * @param {string} title عنوان
     * @param {Object} options گزینه‌های اضافی
     * @returns {Promise<boolean>} نتیجه تأیید
     */
    confirmModal(message, title = 'تأیید', options = {}) {
        return new Promise((resolve) => {
            const {
                confirmText = 'تأیید',
                cancelText = 'انصراف',
                type = 'warning'
            } = options;

            const id = this.createModal({
                title: title,
                content: `
                    <div style="text-align: center; padding: 20px;">
                        <i class="fas fa-question-circle" style="font-size: 3rem; color: var(--warning-color); margin-bottom: 15px;"></i>
                        <p style="font-size: 1.1rem; color: var(--gray-800); margin-bottom: 20px;">${message}</p>
                        
                        <div style="display: flex; gap: 12px; justify-content: center;">
                            <button class="modal-btn modal-btn-secondary" onclick="modalManager.resolveConfirm(false)">
                                <i class="fas fa-times"></i> ${cancelText}
                            </button>
                            <button class="modal-btn modal-btn-primary" onclick="modalManager.resolveConfirm(true)">
                                <i class="fas fa-check"></i> ${confirmText}
                            </button>
                        </div>
                    </div>
                `,
                type: `modal-${type}`,
                footer: false
            });

            // ذخیره resolve function
            this.pendingConfirm = resolve;
            this.openModal(id);
        });
    }

    /**
     * حل کردن Promise تأیید
     * @param {boolean} result نتیجه تأیید
     */
    resolveConfirm(result) {
        if (this.pendingConfirm) {
            this.pendingConfirm(result);
            this.pendingConfirm = null;
        }
        this.closeAllModals();
    }

    /**
     * نمایش مودال ورودی با Promise
     * @param {string} message پیام
     * @param {string} title عنوان
     * @param {Object} options گزینه‌های اضافی
     * @returns {Promise<string|null>} مقدار وارد شده یا null
     */
    promptModal(message, title = 'ورودی', options = {}) {
        return new Promise((resolve) => {
            const {
                placeholder = '',
                defaultValue = '',
                inputType = 'text',
                confirmText = 'تأیید',
                cancelText = 'انصراف'
            } = options;

            const id = this.createModal({
                title: title,
                content: `
                    <div style="padding: 20px;">
                        <p style="font-size: 1.1rem; color: var(--gray-800); margin-bottom: 20px;">${message}</p>
                        
                        <div class="form-group">
                            <input type="${inputType}" class="modal-input" id="promptInput" 
                                   placeholder="${placeholder}" value="${defaultValue}" style="margin-bottom: 20px;">
                        </div>
                        
                        <div style="display: flex; gap: 12px; justify-content: center;">
                            <button class="modal-btn modal-btn-secondary" onclick="modalManager.resolvePrompt(null)">
                                <i class="fas fa-times"></i> ${cancelText}
                            </button>
                            <button class="modal-btn modal-btn-primary" onclick="modalManager.resolvePrompt(document.getElementById('promptInput').value)">
                                <i class="fas fa-check"></i> ${confirmText}
                            </button>
                        </div>
                    </div>
                `,
                type: 'default',
                footer: false
            });

            // ذخیره resolve function
            this.pendingPrompt = resolve;
            this.openModal(id);

            // فوکوس روی input
            setTimeout(() => {
                const input = document.getElementById('promptInput');
                if (input) {
                    input.focus();
                    input.select();
                }
            }, 100);
        });
    }

    /**
     * حل کردن Promise ورودی
     * @param {string|null} value مقدار وارد شده
     */
    resolvePrompt(value) {
        if (this.pendingPrompt) {
            this.pendingPrompt(value);
            this.pendingPrompt = null;
        }
        this.closeAllModals();
    }

    /**
     * نمایش مودال انتخاب با Promise
     * @param {string} message پیام
     * @param {string} title عنوان
     * @param {Array} choices گزینه‌های انتخاب
     * @param {Object} options گزینه‌های اضافی
     * @returns {Promise<string|null>} انتخاب شده یا null
     */
    choiceModal(message, title = 'انتخاب', choices = [], options = {}) {
        return new Promise((resolve) => {
            const {
                cancelText = 'انصراف'
            } = options;

            const choicesHtml = choices.map((choice, index) => `
                <button class="modal-btn modal-btn-secondary" style="width: 100%; margin-bottom: 8px;" 
                        onclick="modalManager.resolveChoice('${choice.value || choice}')">
                    <i class="fas fa-${choice.icon || 'circle'}"></i> ${choice.label || choice}
                </button>
            `).join('');

            const id = this.createModal({
                title: title,
                content: `
                    <div style="padding: 20px;">
                        <p style="font-size: 1.1rem; color: var(--gray-800); margin-bottom: 20px;">${message}</p>
                        
                        <div style="margin-bottom: 20px;">
                            ${choicesHtml}
                        </div>
                        
                        <div style="text-align: center;">
                            <button class="modal-btn modal-btn-secondary" onclick="modalManager.resolveChoice(null)">
                                <i class="fas fa-times"></i> ${cancelText}
                            </button>
                        </div>
                    </div>
                `,
                type: 'default',
                footer: false
            });

            // ذخیره resolve function
            this.pendingChoice = resolve;
            this.openModal(id);
        });
    }

    /**
     * حل کردن Promise انتخاب
     * @param {string|null} choice انتخاب شده
     */
    resolveChoice(choice) {
        if (this.pendingChoice) {
            this.pendingChoice(choice);
            this.pendingChoice = null;
        }
        this.closeAllModals();
    }
}

// ایجاد instance سراسری
const modalManager = new ModalManager();

// توابع سراسری برای استفاده آسان
function openModal(id, options = {}) {
    modalManager.openModal(id, options);
}

function closeModal(id) {
    modalManager.closeModal(id);
}

function closeAllModals() {
    modalManager.closeAllModals();
}

// توابع Promise‌محور برای عملیات حساس
function confirmModal(message, title = 'تأیید', options = {}) {
    return modalManager.confirmModal(message, title, options);
}

function promptModal(message, title = 'ورودی', options = {}) {
    return modalManager.promptModal(message, title, options);
}

function choiceModal(message, title = 'انتخاب', choices = [], options = {}) {
    return modalManager.choiceModal(message, title, choices, options);
}

// Export برای استفاده در ماژول‌ها
if (typeof module !== 'undefined' && module.exports) {
    module.exports = { 
        ModalManager, 
        modalManager, 
        openModal, 
        closeModal, 
        closeAllModals,
        confirmModal,
        promptModal,
        choiceModal
    };
}
