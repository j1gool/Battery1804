<?php
/**
 * کلاس UIComponent برای تولید مودال‌های عمومی
 * سیستم مدیریت مشتری - باطری سیار 1804
 */

class UIComponent
{
    /**
     * ایجاد مودال عمومی
     * @param string $id شناسه مودال
     * @param string $title عنوان مودال
     * @param string $content محتوای مودال
     * @param array $options گزینه‌های اضافی
     * @return string HTML مودال
     */
    public static function modal($id, $title, $content, $options = [])
    {
        $defaultOptions = [
            'type' => 'default',
            'footer' => true,
            'icon' => 'fas fa-window-maximize',
            'size' => 'md',
            'closeable' => true,
            'backdrop' => true
        ];
        
        $options = array_merge($defaultOptions, $options);
        
        $modalHtml = '<div class="modal-overlay ' . $options['type'] . '" id="' . $id . '">';
        $modalHtml .= '<div class="modal-container">';
        
        // هدر مودال
        $modalHtml .= '<div class="modal-header">';
        $modalHtml .= '<span class="modal-title">';
        $modalHtml .= '<i class="' . $options['icon'] . '"></i> ';
        $modalHtml .= htmlspecialchars($title);
        $modalHtml .= '</span>';
        
        if ($options['closeable']) {
            $modalHtml .= '<button class="modal-close">&times;</button>';
        }
        
        $modalHtml .= '</div>';
        
        // بدنه مودال
        $modalHtml .= '<div class="modal-body">';
        $modalHtml .= $content;
        $modalHtml .= '</div>';
        
        // فوتر مودال
        if ($options['footer']) {
            $modalHtml .= '<div class="modal-footer">';
            $modalHtml .= '<div class="modal-info">سیستم مدیریت مشتری - باطری سیار 1804</div>';
            $modalHtml .= '<div class="modal-actions">';
            $modalHtml .= '<button class="modal-btn modal-btn-secondary" onclick="closeModal(\'' . $id . '\')">';
            $modalHtml .= '<i class="fas fa-times"></i> انصراف';
            $modalHtml .= '</button>';
            $modalHtml .= '</div>';
            $modalHtml .= '</div>';
        }
        
        $modalHtml .= '</div>';
        $modalHtml .= '</div>';
        
        return $modalHtml;
    }

    /**
     * ایجاد فرم افزودن منیجر
     * @param string $id شناسه مودال
     * @return string HTML فرم
     */
    public static function addManagerForm($id = 'addManagerModal')
    {
        $csrfToken = Utils::generateCSRFToken();
        
        $formContent = '
            <form id="addManagerForm" novalidate>
                <input type="hidden" name="csrf_token" value="' . $csrfToken . '">
                
                <div class="form-group">
                    <label class="modal-label">
                        نام کامل 
                        <span class="required">*</span>
                    </label>
                    <small class="modal-help">نام و نام خانوادگی کامل منیجر</small>
                    <input type="text" class="modal-input" name="name" required 
                           placeholder="مثال: احمد محمدی">
                    <div class="modal-error" id="name-error"></div>
                </div>
                
                <div class="form-group">
                    <label class="modal-label">
                        شماره تماس 
                        <span class="required">*</span>
                    </label>
                    <small class="modal-help">11 رقم، فقط عدد</small>
                    <input type="tel" class="modal-input" name="phone" required 
                           pattern="[0-9]{11}" maxlength="11" placeholder="09123456789">
                    <div class="modal-error" id="phone-error"></div>
                </div>
                
                <div class="form-group">
                    <label class="modal-label">
                        رمز عبور 
                        <span class="required">*</span>
                    </label>
                    <small class="modal-help">حداقل 8 کاراکتر</small>
                    <input type="password" class="modal-input" name="password" required 
                           minlength="8" placeholder="رمز عبور">
                    <div class="modal-error" id="password-error"></div>
                </div>
                
                <div class="form-group">
                    <label class="modal-label">
                        تأیید رمز عبور 
                        <span class="required">*</span>
                    </label>
                    <input type="password" class="modal-input" name="confirm_password" required 
                           placeholder="تکرار رمز عبور">
                    <div class="modal-error" id="confirm_password-error"></div>
                </div>
                
                <div class="form-group">
                    <label class="modal-label">
                        کد ملی 
                        <span class="optional">(اختیاری)</span>
                    </label>
                    <small class="modal-help">10 رقم</small>
                    <input type="text" class="modal-input" name="national_code" 
                           pattern="[0-9]{10}" maxlength="10" placeholder="1234567890">
                    <div class="modal-error" id="national_code-error"></div>
                </div>
                
                <div class="form-group" style="margin-top: 20px;">
                    <button type="button" class="modal-btn modal-btn-primary" onclick="submitAddManager()">
                        <i class="fas fa-plus"></i> افزودن منیجر
                    </button>
                </div>
            </form>
        ';
        
        return self::modal($id, 'افزودن منیجر جدید', $formContent, [
            'icon' => 'fas fa-user-tie',
            'type' => 'default'
        ]);
    }

    /**
     * ایجاد فرم ویرایش منیجر
     * @param string $id شناسه مودال
     * @return string HTML فرم
     */
    public static function editManagerForm($id = 'editManagerModal')
    {
        $csrfToken = Utils::generateCSRFToken();
        
        $formContent = '
            <form id="editManagerForm" novalidate>
                <input type="hidden" name="csrf_token" value="' . $csrfToken . '">
                <input type="hidden" name="manager_id" id="edit_manager_id">
                
                <div class="form-group">
                    <label class="modal-label">
                        نام کامل 
                        <span class="required">*</span>
                    </label>
                    <input type="text" class="modal-input" name="name" id="edit_name" required>
                    <div class="modal-error" id="name-error"></div>
                </div>
                
                <div class="form-group">
                    <label class="modal-label">
                        شماره تماس 
                        <span class="required">*</span>
                    </label>
                    <input type="tel" class="modal-input" name="phone" id="edit_phone" required>
                    <div class="modal-error" id="phone-error"></div>
                </div>
                
                <div class="form-group">
                    <label class="modal-label">
                        ایمیل
                    </label>
                    <input type="email" class="modal-input" name="email" id="edit_email">
                    <div class="modal-error" id="email-error"></div>
                </div>
                
                <div class="form-group">
                    <label class="modal-label">
                        وضعیت
                    </label>
                    <select class="modal-input" name="is_active" id="edit_is_active">
                        <option value="1">فعال</option>
                        <option value="0">غیرفعال</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="modal-label">
                        یادداشت
                    </label>
                    <textarea class="modal-input" name="notes" id="edit_notes" rows="3"></textarea>
                </div>
                
                <div class="form-group" style="margin-top: 20px;">
                    <button type="button" class="modal-btn modal-btn-primary" onclick="submitEditManager()">
                        <i class="fas fa-save"></i> ذخیره تغییرات
                    </button>
                </div>
            </form>
        ';
        
        return self::modal($id, 'ویرایش منیجر', $formContent, [
            'icon' => 'fas fa-edit',
            'type' => 'default'
        ]);
    }

    /**
     * ایجاد مودال تأیید حذف
     * @param string $id شناسه مودال
     * @param string $title عنوان
     * @param string $message پیام
     * @return string HTML مودال
     */
    public static function confirmDeleteModal($id = 'confirmDeleteModal', $title = 'تأیید حذف', $message = 'آیا مطمئن هستید؟')
    {
        $content = '
            <div style="text-align: center; padding: 20px;">
                <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: #dc3545; margin-bottom: 15px;"></i>
                <p style="font-size: 1.1rem; color: #333; margin-bottom: 20px;">' . htmlspecialchars($message) . '</p>
                
                <div class="form-group">
                    <label class="modal-label">
                        برای تأیید، کلمه <strong>DELETE</strong> را وارد کنید:
                    </label>
                    <input type="text" class="modal-input" name="confirm_delete" placeholder="DELETE">
                    <div class="modal-error" id="confirm_delete-error"></div>
                </div>
                
                <div style="margin-top: 20px;">
                    <button type="button" class="modal-btn modal-btn-primary" onclick="confirmDelete()">
                        <i class="fas fa-trash"></i> حذف
                    </button>
                </div>
            </div>
        ';
        
        return self::modal($id, $title, $content, [
            'icon' => 'fas fa-trash',
            'type' => 'modal-danger'
        ]);
    }

    /**
     * ایجاد مودال پیام موفقیت
     * @param string $message پیام
     * @param string $title عنوان
     * @return string HTML مودال
     */
    public static function successModal($message, $title = 'موفقیت')
    {
        $content = '
            <div style="text-align: center; padding: 20px;">
                <i class="fas fa-check-circle" style="font-size: 3rem; color: #28a745; margin-bottom: 15px;"></i>
                <p style="font-size: 1.1rem; color: #333;">' . htmlspecialchars($message) . '</p>
            </div>
        ';
        
        return self::modal('successModal', $title, $content, [
            'icon' => 'fas fa-check-circle',
            'type' => 'modal-success',
            'footer' => false
        ]);
    }

    /**
     * ایجاد مودال پیام خطا
     * @param string $message پیام
     * @param string $title عنوان
     * @return string HTML مودال
     */
    public static function errorModal($message, $title = 'خطا')
    {
        $content = '
            <div style="text-align: center; padding: 20px;">
                <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: #dc3545; margin-bottom: 15px;"></i>
                <p style="font-size: 1.1rem; color: #333;">' . htmlspecialchars($message) . '</p>
            </div>
        ';
        
        return self::modal('errorModal', $title, $content, [
            'icon' => 'fas fa-exclamation-triangle',
            'type' => 'modal-danger',
            'footer' => false
        ]);
    }

    /**
     * ایجاد مودال اطلاعات
     * @param string $message پیام
     * @param string $title عنوان
     * @return string HTML مودال
     */
    public static function infoModal($message, $title = 'اطلاعات')
    {
        $content = '
            <div style="text-align: center; padding: 20px;">
                <i class="fas fa-info-circle" style="font-size: 3rem; color: #17a2b8; margin-bottom: 15px;"></i>
                <p style="font-size: 1.1rem; color: #333;">' . htmlspecialchars($message) . '</p>
            </div>
        ';
        
        return self::modal('infoModal', $title, $content, [
            'icon' => 'fas fa-info-circle',
            'type' => 'modal-info',
            'footer' => false
        ]);
    }

    /**
     * ایجاد مودال هشدار
     * @param string $message پیام
     * @param string $title عنوان
     * @return string HTML مودال
     */
    public static function warningModal($message, $title = 'هشدار')
    {
        $content = '
            <div style="text-align: center; padding: 20px;">
                <i class="fas fa-exclamation-circle" style="font-size: 3rem; color: #ffc107; margin-bottom: 15px;"></i>
                <p style="font-size: 1.1rem; color: #333;">' . htmlspecialchars($message) . '</p>
            </div>
        ';
        
        return self::modal('warningModal', $title, $content, [
            'icon' => 'fas fa-exclamation-circle',
            'type' => 'modal-warning',
            'footer' => false
        ]);
    }
}
?>
