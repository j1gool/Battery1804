/**
 * مدیریت فیلد تاریخ گارانتی
 * پشتیبانی از فرمت‌های مختلف تاریخ شمسی
 */

class WarrantyDateManager {
    constructor() {
        this.init();
    }

    init() {
        // پیدا کردن تمام فیلدهای تاریخ گارانتی
        this.warrantyFields = document.querySelectorAll('input[name="warranty_date"]');
        
        if (this.warrantyFields.length === 0) {
            console.log('هیچ فیلد تاریخ گارانتی یافت نشد');
            return;
        }

        // اعمال event listener ها
        this.warrantyFields.forEach(field => {
            this.setupField(field);
        });

        console.log(`مدیریت تاریخ گارانتی برای ${this.warrantyFields.length} فیلد فعال شد`);
    }

    setupField(field) {
        // اضافه کردن کلاس مخصوص
        field.classList.add('warranty-date-input');
        
        // ایجاد container برای پیام‌ها
        const container = field.closest('.form-group');
        if (container) {
            container.classList.add('warranty-date-field');
            
            // اضافه کردن hint
            const hint = document.createElement('small');
            hint.className = 'date-format-hint hide';
            hint.textContent = 'فرمت: سال/ماه/روز (مثال: 1382/03/05)';
            container.appendChild(hint);
        }

        // Event listeners
        field.addEventListener('input', (e) => this.handleInput(e));
        field.addEventListener('paste', (e) => this.handlePaste(e));
        field.addEventListener('keyup', (e) => this.handleKeyup(e));
        field.addEventListener('blur', (e) => this.handleBlur(e));
        field.addEventListener('focus', (e) => this.handleFocus(e));
    }

    handleInput(event) {
        const field = event.target;
        const value = field.value;
        
        // نمایش hint
        this.showHint(field);
        
        // فرمت کردن
        this.formatDate(field, value);
    }

    handlePaste(event) {
        const field = event.target;
        
        // تاخیر برای پردازش paste
        setTimeout(() => {
            const value = field.value;
            this.formatDate(field, value);
        }, 10);
    }

    handleKeyup(event) {
        const field = event.target;
        const value = field.value;
        
        // فرمت کردن
        this.formatDate(field, value);
    }

    handleBlur(event) {
        const field = event.target;
        const value = field.value;
        
        // مخفی کردن hint
        this.hideHint(field);
        
        // اعتبارسنجی نهایی
        this.validateDate(field, value);
    }

    handleFocus(event) {
        const field = event.target;
        
        // نمایش hint
        this.showHint(field);
    }

    formatDate(field, value) {
        if (!value || value.trim() === '') {
            field.value = '';
            this.clearMessages(field);
            return;
        }

        // اگر قبلاً فرمت شده (دارای / است)
        if (value.includes('/')) {
            this.handleFormattedDate(field, value);
            return;
        }

        // حذف همه کاراکترهای غیرعددی
        const numericValue = value.replace(/\D/g, '');
        
        // اگر طول کمتر از 8 است
        if (numericValue.length < 8) {
            field.value = numericValue;
            this.clearMessages(field);
            return;
        }

        // اگر طول 8 است
        if (numericValue.length === 8) {
            const formatted = this.format8DigitDate(numericValue);
            field.value = formatted;
            this.showSuccess(field, 'تاریخ فرمت شد');
            return;
        }

        // اگر طول بیشتر از 8 است
        if (numericValue.length > 8) {
            const truncated = numericValue.slice(0, 8);
            const formatted = this.format8DigitDate(truncated);
            field.value = formatted;
            this.showSuccess(field, 'تاریخ فرمت شد');
            return;
        }
    }

    handleFormattedDate(field, value) {
        // بررسی فرمت YYYY/MM/DD
        if (value.match(/^\d{4}\/\d{2}\/\d{2}$/)) {
            field.value = value;
            this.showSuccess(field, 'تاریخ معتبر');
            return;
        }

        // بررسی فرمت DD/MM/YYYY و تبدیل به YYYY/MM/DD
        if (value.match(/^\d{2}\/\d{2}\/\d{4}$/)) {
            const parts = value.split('/');
            const day = parts[0];
            const month = parts[1];
            const year = parts[2];
            field.value = year + '/' + month + '/' + day;
            this.showSuccess(field, 'تاریخ فرمت شد');
            return;
        }

        // فرمت نامعتبر
        this.showError(field, 'فرمت تاریخ نامعتبر است');
    }

    format8DigitDate(numericValue) {
        // برعکس کردن کل رشته: 13071405 -> 50407131
        const reversed = numericValue.split('').reverse().join('');
        
        // استخراج قسمت‌ها از رشته برعکس شده
        const year = reversed.substring(0, 4);   // 1405
        const month = reversed.substring(4, 6);  // 07
        const day = reversed.substring(6, 8);    // 13
        
        return year + '/' + month + '/' + day;
    }

    isValidYear(year) {
        const yearNum = parseInt(year);
        return yearNum >= 1300 && yearNum <= 1500;
    }

    validateDate(field, value) {
        if (!value || value.trim() === '') {
            this.clearMessages(field);
            return true;
        }

        // بررسی فرمت نهایی
        if (value.match(/^\d{4}\/\d{2}\/\d{2}$/)) {
            const parts = value.split('/');
            const year = parseInt(parts[0]);
            const month = parseInt(parts[1]);
            const day = parseInt(parts[2]);

            // بررسی محدوده‌های منطقی
            if (year >= 1300 && year <= 1500 && 
                month >= 1 && month <= 12 && 
                day >= 1 && day <= 31) {
                this.showSuccess(field, 'تاریخ معتبر');
                return true;
            }
        }

        this.showError(field, 'تاریخ نامعتبر است');
        return false;
    }

    showHint(field) {
        const container = field.closest('.warranty-date-field');
        if (container) {
            const hint = container.querySelector('.date-format-hint');
            if (hint) {
                hint.classList.remove('hide');
                hint.classList.add('show');
            }
        }
    }

    hideHint(field) {
        const container = field.closest('.warranty-date-field');
        if (container) {
            const hint = container.querySelector('.date-format-hint');
            if (hint) {
                hint.classList.remove('show');
                hint.classList.add('hide');
            }
        }
    }

    showSuccess(field, message) {
        this.clearMessages(field);
        field.classList.remove('error');
        field.classList.add('success', 'formatted');
        
        const container = field.closest('.warranty-date-field');
        if (container) {
            let successMsg = container.querySelector('.success-message');
            if (!successMsg) {
                successMsg = document.createElement('div');
                successMsg.className = 'success-message';
                container.appendChild(successMsg);
            }
            successMsg.textContent = message;
            successMsg.classList.add('show');
        }
    }

    showError(field, message) {
        this.clearMessages(field);
        field.classList.remove('success', 'formatted');
        field.classList.add('error');
        
        const container = field.closest('.warranty-date-field');
        if (container) {
            let errorMsg = container.querySelector('.error-message');
            if (!errorMsg) {
                errorMsg = document.createElement('div');
                errorMsg.className = 'error-message';
                container.appendChild(errorMsg);
            }
            errorMsg.textContent = message;
            errorMsg.classList.add('show');
        }
    }

    clearMessages(field) {
        field.classList.remove('error', 'success', 'formatted');
        
        const container = field.closest('.warranty-date-field');
        if (container) {
            const successMsg = container.querySelector('.success-message');
            const errorMsg = container.querySelector('.error-message');
            
            if (successMsg) {
                successMsg.classList.remove('show');
            }
            if (errorMsg) {
                errorMsg.classList.remove('show');
            }
        }
    }

    // متد عمومی برای فرمت کردن تاریخ
    static formatDate(value) {
        if (!value || value.trim() === '') {
            return '';
        }

        // اگر قبلاً فرمت شده
        if (value.includes('/')) {
            if (value.match(/^\d{4}\/\d{2}\/\d{2}$/)) {
                return value;
            }
            if (value.match(/^\d{2}\/\d{2}\/\d{4}$/)) {
                const parts = value.split('/');
                return parts[2] + '/' + parts[1] + '/' + parts[0];
            }
        }

        // حذف کاراکترهای غیرعددی
        const numericValue = value.replace(/\D/g, '');
        
        if (numericValue.length < 8) {
            return numericValue;
        }

        if (numericValue.length >= 8) {
            const truncated = numericValue.slice(0, 8);
            
            // برعکس کردن کل رشته: 13071405 -> 50407131
            const reversed = truncated.split('').reverse().join('');
            
            // استخراج قسمت‌ها از رشته برعکس شده
            const year = reversed.substring(0, 4);   // 1405
            const month = reversed.substring(4, 6);  // 07
            const day = reversed.substring(6, 8);    // 13
            
            return year + '/' + month + '/' + day;
        }

        return value;
    }
}

// راه‌اندازی خودکار
document.addEventListener('DOMContentLoaded', function() {
    // ایجاد instance جدید
    window.warrantyDateManager = new WarrantyDateManager();
    
    // اضافه کردن متد به window برای استفاده عمومی
    window.formatWarrantyDate = WarrantyDateManager.formatDate;
    
    console.log('مدیریت تاریخ گارانتی راه‌اندازی شد');
});

// تست تابع
console.log('تست فرمت تاریخ:');
console.log('13071405 ->', WarrantyDateManager.formatDate('13071405')); // باید بشه 1405/07/13
console.log('13820305 ->', WarrantyDateManager.formatDate('13820305')); // باید بشه 1403/05/28
console.log('14000101 ->', WarrantyDateManager.formatDate('14000101')); // باید بشه 1400/01/01
