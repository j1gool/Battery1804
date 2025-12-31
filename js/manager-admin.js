/**
 * JavaScript برای ناوبری تب‌های صفحه مدیریت منیجرها
 */

class ManagerTabNavigation {
    constructor() {
        this.currentTab = 'list';
        this.searchTerms = {
            list: '',
            refers: ''
        };
        this.searchPlaceholders = {
            list: 'جستجو بر اساس نام، شماره یا کد معرف',
            refers: 'نام، شماره یا کد معرف معرف‌ها را وارد کنید',
            default: 'جستجو کنید...'
        };
        this.init();
    }

    init() {
        // اضافه کردن event listener به تب‌ها
        document.querySelectorAll('.manager-tabs button').forEach(tab => {
            tab.addEventListener('click', (e) => {
                const section = e.currentTarget.getAttribute('data-section');
                this.switchTab(section);
            });
        });

        this.initGlobalSearch();
        // بارگذاری محتوای اولیه
        this.updateButtonVisibility(this.currentTab);
        this.updateSearchUI(this.currentTab);
        this.loadContent(this.currentTab);
    }

    getCurrentCSRFToken() {
        // دریافت CSRF token از متغیر سراسری یا meta tag
        if (typeof window.csrf_token !== 'undefined') {
            return window.csrf_token;
        }
        
        const metaTag = document.querySelector('meta[name="csrf-token"]');
        if (metaTag) {
            return metaTag.getAttribute('content');
        }
        
        // اگر هیچ کدام موجود نبود، از localStorage یا sessionStorage دریافت کن
        return localStorage.getItem('csrf_token') || sessionStorage.getItem('csrf_token') || '';
    }

    switchTab(section) {
        // حذف کلاس active از همه تب‌ها
        document.querySelectorAll('.manager-tabs button').forEach(tab => {
            tab.classList.remove('active');
        });

        // اضافه کردن کلاس active به تب انتخاب شده
        const activeTab = document.querySelector(`[data-section="${section}"]`);
        if (activeTab) {
            activeTab.classList.add('active');
        }

        // مدیریت نمایش دکمه‌ها بر اساس تب فعال
        this.updateButtonVisibility(section);

        // بارگذاری محتوا
        this.loadContent(section);
        this.currentTab = section;
        this.updateSearchUI(section);
    }

    updateButtonVisibility(activeSection) {
        const btnAddOperator = document.getElementById('btnAddOperator');
        const btnAddReferrer = document.getElementById('btnAddReferrer');
        
        if (btnAddOperator && btnAddReferrer) {
            // مخفی کردن همه دکمه‌ها
            btnAddOperator.style.display = 'none';
            btnAddReferrer.style.display = 'none';
            
            // نمایش دکمه مناسب بر اساس تب فعال
            if (activeSection === 'list') {
                btnAddOperator.style.display = 'block';
            } else if (activeSection === 'refers') {
                btnAddReferrer.style.display = 'block';
            }
        }
    }

    async loadContent(section) {
        const contentDiv = document.getElementById('manager-content');
        
        // نمایش loading
        contentDiv.innerHTML = `
            <div class="text-center py-5">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">در حال بارگذاری...</span>
                </div>
                <p class="mt-3 text-muted">در حال بارگذاری...</p>
            </div>
        `;

        try {
            let url = '';
            let method = 'GET';
            let data = null;

            switch (section) {
                case 'list':
                    url = `/Manager/admin/ajax/get_managers_list.php?v=${Date.now()}`;
                    break;
                case 'refers':
                    url = `/Manager/admin/ajax/get_manager_referrers.php`;
                    break;
                case 'commission':
                    url = `/Manager/admin/ajax/get_commission_settings.php`;
                    break;
                case 'coworkers':
                    url = `/Manager/admin/ajax/get_coworkers.php`;
                    break;
                case 'settlement':
                    url = `/Manager/admin/ajax/get_settlement_data.php`;
                    break;
                case 'reports':
                    url = `/Manager/admin/ajax/get_reports.php?type=recent`;
                    break;
                default:
                    url = `/Manager/admin/ajax/get_managers_list.php?v=${Date.now()}`;
            }

            url = this.appendSearchParam(url, section);

            const response = await fetch(url, {
                method: method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': window.csrf_token
                },
                body: data ? JSON.stringify(data) : null
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();
            
            if (result.success) {
                if (section === 'reports') {
                    this.renderReports(result.data);
                } else if (section === 'settlement') {
                    this.renderSettlement(result.data);
                } else {
                    contentDiv.innerHTML = result.html;
                    this.initContentEvents();
                }
            } else {
                contentDiv.innerHTML = `
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        ${result.message || 'خطا در بارگذاری محتوا'}
                    </div>
                `;
            }

        } catch (error) {
            console.error('Error loading content:', error);
            contentDiv.innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    خطا در بارگذاری محتوا: ${error.message}
                    <br><small>لطفا صفحه را رفرش کنید یا با مدیر سیستم تماس بگیرید.</small>
                </div>
            `;
        }
    }

    appendSearchParam(url, section) {
        if (!this.searchTerms || !(section in this.searchTerms)) {
            return url;
        }

        const term = this.searchTerms[section];
        if (!term) {
            return url;
        }

        const separator = url.includes('?') ? '&' : '?';
        return `${url}${separator}search=${encodeURIComponent(term)}`;
    }

    initGlobalSearch() {
        this.searchForm = document.getElementById('managerSearchForm');
        this.searchInput = document.getElementById('managerSearchInput');
        this.resetSearchBtn = document.getElementById('managerSearchReset');

        if (this.searchForm && this.searchInput) {
            this.searchForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const value = this.searchInput.value.trim();
                this.applySearch(value, this.currentTab);
            });
        }

        if (this.resetSearchBtn) {
            this.resetSearchBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.clearSearch(this.currentTab);
            });
        }
    }

    applySearch(term, section) {
        if (!(section in this.searchTerms)) {
            return;
        }
        this.searchTerms[section] = term;
        this.updateSearchUI(section);
        this.loadContent(section);
    }

    clearSearch(section) {
        if (!(section in this.searchTerms)) {
            return;
        }
        this.searchTerms[section] = '';
        this.updateSearchUI(section);
        this.loadContent(section);
    }

    updateSearchUI(section) {
        if (!this.searchInput) {
            return;
        }
        const placeholder = this.searchPlaceholders[section] || this.searchPlaceholders.default;
        this.searchInput.placeholder = placeholder;
        this.searchInput.value = this.searchTerms[section] || '';

        if (this.resetSearchBtn) {
            this.resetSearchBtn.disabled = !(this.searchTerms[section]);
        }
    }

    initContentEvents() {
        // اضافه کردن event listener به دکمه‌های داخل محتوا
        const contentDiv = document.getElementById('manager-content');
        
        // دکمه افزودن منیجر (دکمه شناور)
        const addManagerBtn = document.querySelector('.add-manager-btn');
        if (addManagerBtn) {
            addManagerBtn.addEventListener('click', () => {
                this.showAddManagerModal();
            });
        }
        
        // دکمه افزودن منیجر در حالت خالی
        const addManagerBtnEmpty = contentDiv.querySelector('.add-manager-btn');
        if (addManagerBtnEmpty) {
            addManagerBtnEmpty.addEventListener('click', () => {
                this.showAddManagerModal();
            });
        }

        // دکمه‌های ویرایش منیجر
        contentDiv.querySelectorAll('.edit-manager-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                
                // دریافت managerId از دکمه یا والدین آن
                let managerId = btn.getAttribute('data-manager-id');
                if (!managerId) {
                    managerId = e.target.closest('[data-manager-id]')?.getAttribute('data-manager-id');
                }
                
                if (managerId) {
                    this.showEditManagerModal(managerId);
                } else {
                    console.error('Manager ID not found');
                    this.showAlert('danger', 'خطا در دریافت شناسه منیجر');
                }
            });
        });

        // دکمه‌های حذف منیجر
        contentDiv.querySelectorAll('.delete-manager-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                
                // دریافت managerId از دکمه یا والدین آن
                let managerId = btn.getAttribute('data-manager-id');
                if (!managerId) {
                    managerId = e.target.closest('[data-manager-id]')?.getAttribute('data-manager-id');
                }
                
                if (managerId) {
                    this.showDeleteManagerModal(managerId);
                } else {
                    console.error('Manager ID not found');
                    this.showAlert('danger', 'خطا در دریافت شناسه منیجر');
                }
            });
        });

        // دکمه‌های مشاهده معرف‌ها
        contentDiv.querySelectorAll('.view-referrers-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const managerId = e.target.getAttribute('data-manager-id');
                this.showManagerReferrers(managerId);
            });
        });

        // دکمه‌های مشاهده آمار اپراتور
        const statsButtons = contentDiv.querySelectorAll('.view-manager-stats-btn');
        console.log('Found stats buttons:', statsButtons.length);
        
        statsButtons.forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                const managerId = e.currentTarget.getAttribute('data-manager-id');
                console.log('Button clicked, Manager ID:', managerId);
                console.log('Button element:', e.currentTarget);
                this.showManagerStats(managerId);
            });
        });

        // دکمه‌های حذف معرف
        contentDiv.querySelectorAll('.ref-delete-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                
                const referrerId = btn.getAttribute('data-referrer-id');
                if (referrerId) {
                    this.showDeleteReferrerModal(referrerId);
                } else {
                    console.error('Referrer ID not found');
                    this.showAlert('danger', 'خطا در دریافت شناسه معرف');
                }
            });
        });
    }

    showAddManagerModal() {
        // نمایش مودال افزودن منیجر که در HTML موجود است
        const modal = new bootstrap.Modal(document.getElementById('addManagerModal'));
        modal.show();
    }

    showAddReferrerModal() {
        // بارگذاری لیست منیجرها برای انتخاب
        this.loadManagersForReferrer();
        
        // نمایش مودال افزودن معرف
        const modal = new bootstrap.Modal(document.getElementById('addReferrerModal'));
        modal.show();
    }

    async loadManagersForReferrer() {
        try {
            const response = await fetch('/Manager/admin/ajax/get_managers_list.php?for_referrer=1');
            const result = await response.json();
            
            const selectElement = document.getElementById('addRefManager');
            selectElement.innerHTML = '<option value="">انتخاب منیجر</option>';
            
            if (result.success && result.managers) {
                result.managers.forEach(manager => {
                    const option = document.createElement('option');
                    option.value = manager.id;
                    // نمایش نقش کاربر در کنار نام
                    const roleText = manager.role === 'admin' ? 'ادمین' : 'منیجر';
                    option.textContent = `${manager.name} (${roleText})`;
                    selectElement.appendChild(option);
                });
            }
        } catch (error) {
            console.error('Error loading managers for referrer:', error);
            this.showAlert('danger', 'خطا در بارگذاری لیست منیجرها');
        }
    }

    // CSRF functions removed - no longer needed for add referrer

    async submitAddReferrer() {
        const form = document.getElementById('addReferrerForm');
        const formData = new FormData(form);

        console.log('Form data:', Object.fromEntries(formData));

        try {
            const response = await fetch('/Manager/admin/ajax/add_referrer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                credentials: 'include', // برای حفظ session
                body: new URLSearchParams(formData)
            });

            const result = await response.json();

            if (result.success) {
                // بستن مودال
                const modal = bootstrap.Modal.getInstance(document.getElementById('addReferrerModal'));
                modal.hide();

                // نمایش پیام موفقیت
                this.showAlert('success', result.message);

                // بارگذاری مجدد لیست معرف‌ها
                this.loadContent('refers');
            } else {
                console.error('Server error:', result);
                this.showAlert('danger', result.message || 'خطا در افزودن معرف');
            }

        } catch (error) {
            console.error('Network error adding referrer:', error);
            this.showAlert('danger', 'خطا در ارتباط با سرور. لطفاً اتصال اینترنت خود را بررسی کنید.');
        }
    }

    async submitAddManager() {
        const form = document.getElementById('addManagerForm');
        const formData = new FormData(form);

        const csrfToken = this.getCurrentCSRFToken();

        try {
            const response = await fetch('/ajax/add_manager.php', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'include',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                // بستن مودال
                const modal = bootstrap.Modal.getInstance(document.getElementById('addManagerModal'));
                modal.hide();

                // نمایش پیام موفقیت
                this.showAlert('success', result.message);

                // بارگذاری مجدد لیست
                this.loadContent('list');
            } else {
                this.showAlert('danger', result.message);
            }

        } catch (error) {
            console.error('Error adding manager:', error);
            this.showAlert('danger', 'خطا در افزودن منیجر');
        }
    }

    showEditManagerModal(managerId) {
        // دریافت اطلاعات منیجر و نمایش مودال ویرایش
        this.getManagerDetails(managerId).then(manager => {
            if (manager) {
                this.showEditForm(manager);
            } else {
                this.showAlert('danger', 'خطا در دریافت اطلاعات منیجر');
            }
        });
    }

    async getManagerDetails(managerId) {
        console.log('Getting manager details for ID:', managerId);
        
        try {
            const response = await fetch(`/ajax/get_manager_details.php?id=${managerId}`);
            const result = await response.json();
            
            console.log('Manager details response:', result);
            
            if (result.success) {
                return result.manager;
            } else {
                throw new Error(result.message);
            }
        } catch (error) {
            console.error('Error getting manager details:', error);
            return null;
        }
    }

    showEditForm(manager) {
        const modalHtml = `
            <div class="modal fade" id="editManagerModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">ویرایش منیجر: ${manager.name}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <form id="editManagerForm">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="editManagerName" class="form-label">نام کامل</label>
                                            <input type="text" class="form-control" id="editManagerName" name="name" 
                                                   value="${manager.name}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="editManagerPhone" class="form-label">شماره تماس</label>
                                            <input type="tel" class="form-control" id="editManagerPhone" name="phone" 
                                                   value="${manager.phone}" required>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="editManagerReferralCode" class="form-label">کد معرف</label>
                                            <input type="text" class="form-control" id="editManagerReferralCode" name="referral_code" 
                                                   value="${manager.referral_code || manager.phone}" 
                                                   placeholder="کد معرف اختصاصی">
                                            <small class="text-muted">اگر خالی بگذارید، شماره تماس استفاده می‌شود</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="editManagerRole" class="form-label">نقش کاربر</label>
                                            <select class="form-select" id="editManagerRole" name="role">
                                                <option value="manager" ${manager.role === 'manager' ? 'selected' : ''}>منیجر</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="mb-3">
                                            <label for="editManagerPassword" class="form-label">رمز عبور جدید</label>
                                            <input type="password" class="form-control" id="editManagerPassword" name="password" 
                                                   placeholder="خالی بگذارید تا تغییر نکند">
                                        </div>
                                    </div>
                                </div>
                                
                                <input type="hidden" name="manager_id" value="${manager.id}">
                                <input type="hidden" name="csrf_token" value="${window.csrf_token}">
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                            <button type="button" class="btn btn-primary" onclick="managerTabNav.submitEditManager()">ذخیره تغییرات</button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // حذف مودال قبلی اگر وجود دارد
        const existingModal = document.getElementById('editManagerModal');
        if (existingModal) {
            existingModal.remove();
        }

        // اضافه کردن مودال جدید
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        // نمایش مودال
        const modal = new bootstrap.Modal(document.getElementById('editManagerModal'));
        modal.show();
    }

    async submitEditManager() {
        const form = document.getElementById('editManagerForm');
        const formData = new FormData(form);
        
        // دریافت CSRF token برای هدر
        const csrfToken = this.getCurrentCSRFToken();

        try {
            const response = await fetch('/ajax/edit_manager.php', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'include',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                // بستن مودال
                const modal = bootstrap.Modal.getInstance(document.getElementById('editManagerModal'));
                modal.hide();

                // نمایش پیام موفقیت
                this.showAlert('success', result.message);

                // بارگذاری مجدد لیست
                this.loadContent('list');
            } else {
                this.showAlert('danger', result.message);
            }

        } catch (error) {
            console.error('Error editing manager:', error);
            this.showAlert('danger', 'خطا در ویرایش منیجر');
        }
    }

    showDeleteManagerModal(managerId) {
        // نمایش مودال تأیید حذف
        const modalHtml = `
            <div class="modal fade" id="deleteManagerModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">تأیید حذف منیجر</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>هشدار!</strong> آیا مطمئن هستید که می‌خواهید این منیجر را حذف کنید؟
                                <br><br>
                                این عمل قابل بازگشت نیست و تمام اطلاعات مربوط به این منیجر پاک خواهد شد.
                            </div>
                            <input type="hidden" id="deleteManagerId" value="${managerId}">
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                            <button type="button" class="btn btn-danger" onclick="managerTabNav.confirmDeleteManager()">
                                <i class="fas fa-trash"></i> حذف منیجر
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // حذف مودال قبلی اگر وجود دارد
        const existingModal = document.getElementById('deleteManagerModal');
        if (existingModal) {
            existingModal.remove();
        }

        // اضافه کردن مودال جدید
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        // نمایش مودال
        const modal = new bootstrap.Modal(document.getElementById('deleteManagerModal'));
        modal.show();
    }

    async confirmDeleteManager() {
        const managerId = document.getElementById('deleteManagerId').value;
        
        try {
            // دریافت CSRF token
            const csrfToken = this.getCurrentCSRFToken();
            
            const response = await fetch('/ajax/delete_manager.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                credentials: 'include',
                body: JSON.stringify({
                    manager_id: managerId,
                    csrf_token: csrfToken
                })
            });

            const result = await response.json();

            if (result.success) {
                // بستن مودال
                const modal = bootstrap.Modal.getInstance(document.getElementById('deleteManagerModal'));
                modal.hide();

                // نمایش پیام موفقیت
                this.showAlert('success', result.message);

                // بارگذاری مجدد لیست
                this.loadContent('list');
            } else {
                this.showAlert('danger', result.message);
            }

        } catch (error) {
            console.error('Error deleting manager:', error);
            this.showAlert('danger', 'خطا در حذف منیجر');
        }
    }

    showManagerReferrers(managerId) {
        // نمایش معرف‌های منیجر
        console.log('Show referrers for manager:', managerId);
    }

    async showManagerStats(managerId) {
        try {
            console.log('Manager ID:', managerId);
            
            if (!managerId) {
                this.showAlert('danger', 'شناسه منیجر مشخص نشده است');
                return;
            }
            
            // نمایش مودال سفارشی با لودینگ
            const modal = document.getElementById('managerStatsModal');
            modal.classList.add('show');
            
            // دریافت آمار منیجر
            const url = `/Manager/admin/ajax/get_manager_stats.php?id=${encodeURIComponent(managerId)}`;
            console.log('Fetching URL:', url);
            const response = await fetch(url);
            const data = await response.json();
            
            console.log('Full API Response:', data); // Debug کامل
            
            if (data.success) {
                // پر کردن اطلاعات منیجر
                document.getElementById('statsManagerName').textContent = data.manager_name || '-';
                document.getElementById('statsManagerPhone').textContent = data.manager_phone || '-';
                document.getElementById('statsTotalRefs').textContent = data.total_referrers || 0;
                
                // نمایش آمار فروش
                document.getElementById('statsReferrerSales').textContent = new Intl.NumberFormat('fa-IR').format(data.referrer_sales || 0);
                document.getElementById('statsDirectSales').textContent = new Intl.NumberFormat('fa-IR').format(data.direct_sales || 0);
                document.getElementById('statsDirectSalesCount').textContent = data.direct_sales_count || 0;
                document.getElementById('statsTotalSales').textContent = new Intl.NumberFormat('fa-IR').format(data.total_sales || 0);
                
                // نمایش تعداد فروش‌های مستقیم در تب (هر دو جا)
                const directCountElements = document.querySelectorAll('#directSalesCount');
                directCountElements.forEach(el => {
                    el.textContent = data.direct_sales_count || 0;
                });
                
                // نمایش لیست معرف‌ها
                const tbody = document.getElementById('statsRefList');
                tbody.innerHTML = '';
                
                if (data.referrers && data.referrers.length > 0) {
                    data.referrers.forEach(referrer => {
                        const row = document.createElement('tr');
                        row.innerHTML = `
                            <td>${referrer.ref_name}</td>
                            <td>${referrer.ref_phone}</td>
                            <td>${referrer.sales_count}</td>
                            <td style="font-weight: 600; color: #094251;">${new Intl.NumberFormat('fa-IR').format(referrer.total_sales)} ریال</td>
                        `;
                        tbody.appendChild(row);
                    });
                } else {
                    tbody.innerHTML = '<tr><td colspan="4" class="custom-empty-state"><i class="fas fa-inbox"></i><p>هیچ معرفی ثبت نشده</p></td></tr>';
                }
                
                // نمایش لیست فروش‌های مستقیم
                const directTbody = document.getElementById('statsDirectSalesList');
                console.log('Direct tbody element:', directTbody); // Debug
                
                if (!directTbody) {
                    console.error('Element statsDirectSalesList not found!');
                    return;
                }
                
                directTbody.innerHTML = '';
                
                console.log('Direct sales list from API:', data.direct_sales_list); // Debug
                console.log('Direct sales count:', data.direct_sales_list ? data.direct_sales_list.length : 0);
                
                if (data.direct_sales_list && data.direct_sales_list.length > 0) {
                    data.direct_sales_list.forEach((sale, index) => {
                        console.log(`Rendering sale ${index}:`, sale); // Debug
                        const row = document.createElement('tr');
                        const purchaseDate = sale.purchase_date_jalali || sale.purchase_date || '-';
                        const finalAmount = sale.final_amount || sale.total_amount || 0;
                        
                        row.innerHTML = `
                            <td><strong style="color: #094251;">#${sale.invoice_number || sale.id}</strong></td>
                            <td style="font-weight: 500;">${sale.customer_name || 'نامشخص'}</td>
                            <td style="color: #6c757d;">${sale.customer_phone || '-'}</td>
                            <td style="color: #4CAF50; font-weight: 700; font-size: 1.05rem;">${new Intl.NumberFormat('fa-IR').format(finalAmount)} ریال</td>
                            <td style="color: #6c757d; direction: ltr; text-align: right;">${purchaseDate}</td>
                        `;
                        directTbody.appendChild(row);
                    });
                } else {
                    console.log('No direct sales found'); // Debug
                    directTbody.innerHTML = '<tr><td colspan="5" class="custom-empty-state"><i class="fas fa-shopping-cart"></i><p>هیچ فروش مستقیمی ثبت نشده</p></td></tr>';
                }
            } else {
                this.showAlert('danger', data.message || 'خطا در دریافت آمار منیجر');
                closeManagerStatsModal();
            }
        } catch (error) {
            this.showAlert('danger', 'خطا در دریافت آمار منیجر');
        }
    }

    renderSettlement(data) {
        const contentDiv = document.getElementById('manager-content');
        
        const users = data.users || [];
        const stats = data.stats || {};
        
        contentDiv.innerHTML = `
            <div class="settlement-container">
                <div class="settlement-header">
                    <h3><i class="fas fa-money-bill-wave"></i> تسویه حساب</h3>
                    <div class="settlement-stats">
                        <div class="stat-card">
                            <div class="stat-value">${stats.total_users || 0}</div>
                            <div class="stat-label">کاربران قابل تسویه</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-value">${this.formatCurrency(stats.total_balance || 0)}</div>
                            <div class="stat-label">مجموع موجودی</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-value">${stats.total_pending_sales || 0}</div>
                            <div class="stat-label">فروش در انتظار</div>
                        </div>
                    </div>
                </div>
                
                <div class="settlement-content">
                    ${users.length > 0 ? `
                        <div class="table-responsive">
                            <table class="table table-striped settlement-table">
                                <thead>
                                    <tr>
                                        <th>نام کاربر</th>
                                        <th>نقش</th>
                                        <th>فروش در انتظار</th>
                                        <th>موجودی / میانگین</th>
                                        <th>مجموع فروش</th>
                                        <th>پیشنهاد تسویه</th>
                                        <th>آخرین تسویه</th>
                                        <th>عملیات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${users.map(user => `
                                        <tr>
                                            <td>
                                                <div class="user-info">
                                                    <div class="user-name">${user.name}</div>
                                                    <div class="user-phone">${user.phone}</div>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="role-badge ${user.role}">
                                                    ${user.role === 'manager' ? 'منیجر' : 'معرف'}
                                                </span>
                                            </td>
                                            <td>
                                                <div class="fw-bold">${user.pending_sales_count || 0} نفر</div>
                                                <small class="text-muted">کل: ${user.lifetime_sales_count || 0}</small>
                                            </td>
                                            <td>
                                                <div class="balance-cell">
                                                    <span class="balance-amount">${this.formatCurrency(typeof user.wallet_balance !== 'undefined' ? user.wallet_balance : (user.balance || 0))}</span>
                                                </div>
                                                <small class="text-muted">میانگین: ${this.formatCurrency(user.average_sale_amount || 0)}</small>
                                            </td>
                                            <td>${this.formatCurrency(user.total_sales)}</td>
                                            <td>${user.default_settle_count || user.pending_sales_count || 0}</td>
                                            <td class="balance-cell">
                                                ${user.last_settlement_at ? 
                                                    new Date(user.last_settlement_at).toLocaleDateString('fa-IR') : 
                                                    'هیچ‌گاه'
                                                }
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <button class="btn btn-sm btn-info" onclick="managerTabNav.showUserDetails(${user.id})">
                                                        <i class="fas fa-eye"></i> جزئیات
                                                    </button>
                                                    <button class="btn btn-sm btn-success" onclick="managerTabNav.settleUser(${user.id}, '${user.name}', ${(typeof user.wallet_balance !== 'undefined' ? user.wallet_balance : (user.balance || 0))}, ${user.pending_sales_count || 0}, ${user.default_settle_count || 0})">
                                                        <i class="fas fa-money-bill-wave"></i> تسویه
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    ` : `
                        <div class="empty-state">
                            <i class="fas fa-money-bill-wave"></i>
                            <h4>هیچ کاربری برای تسویه موجود نیست</h4>
                            <p>در حال حاضر هیچ کاربری با موجودی قابل تسویه وجود ندارد.</p>
                        </div>
                    `}
                </div>
            </div>
        `;
    }

    renderReports(data) {
        const contentDiv = document.getElementById('manager-content');
        
        contentDiv.innerHTML = `
            <div class="reports-container">
                <div class="reports-header">
                    <h3><i class="fas fa-chart-bar"></i> گزارش‌گیری و آمار</h3>
                    <p class="text-muted">نمایش آمار و گزارش‌های سیستم</p>
                </div>
                
                <div class="report-tabs">
                    <button class="report-tab-btn active" onclick="window.managerTabNav.loadReport('recent')">
                        <i class="fas fa-shopping-cart"></i> خریدهای اخیر
                    </button>
                    <button class="report-tab-btn" onclick="window.managerTabNav.loadReport('finance')">
                        <i class="fas fa-chart-line"></i> گردش مالی ماهانه
                    </button>
                    <button class="report-tab-btn" onclick="window.managerTabNav.loadReport('top_managers')">
                        <i class="fas fa-trophy"></i> رتبه‌بندی منیجرها
                    </button>
                </div>
                
                <div id="report-content" class="report-content">
                    <div class="text-center py-5">
                        <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                        <p class="text-muted">یکی از گزارش‌ها را انتخاب کنید</p>
                    </div>
                </div>
            </div>
        `;
        
        // بارگذاری گزارش پیش‌فرض (خریدهای اخیر)
        this.loadReport('recent');
    }

    async loadReport(type) {
        const reportContent = document.getElementById('report-content');
        
        // نمایش loading
        reportContent.innerHTML = `
            <div class="text-center py-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">در حال بارگذاری...</span>
                </div>
                <p class="mt-2">در حال بارگذاری گزارش...</p>
            </div>
        `;

        try {
            const response = await fetch(`/Manager/admin/ajax/get_reports.php?type=${type}`);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            
            if (result.success) {
                this.renderReportContent(type, result.data);
            } else {
                reportContent.innerHTML = `
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        ${result.message || 'خطا در دریافت گزارش'}
                    </div>
                `;
            }
            
        } catch (error) {
            console.error('Error loading report:', error);
            reportContent.innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    خطا در بارگذاری گزارش. لطفا دوباره تلاش کنید.
                </div>
            `;
        }
    }

    renderReportContent(type, data) {
        switch (type) {
            case 'recent':
                this.renderRecentPurchases(data);
                break;
            case 'finance':
                this.renderFinanceChart(data);
                break;
            case 'top_managers':
                this.renderTopManagers(data);
                break;
        }
    }

    renderRecentPurchases(data) {
        const reportContent = document.getElementById('report-content');
        
        if (!data || data.length === 0) {
            reportContent.innerHTML = `
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-shopping-cart"></i> خریدهای اخیر</h5>
                    </div>
                    <div class="card-body text-center py-5">
                        <i class="fas fa-shopping-cart fa-3x text-muted mb-3"></i>
                        <p class="text-muted">هیچ خرید اخیری یافت نشد</p>
                    </div>
                </div>
            `;
            return;
        }
        
        const tableRows = data.map(purchase => `
            <tr>
                <td>
                    <div>
                        <div class="fw-bold">${purchase.customer || 'نامشخص'}</div>
                        <small class="text-muted">${purchase.customer_phone || 'شماره تماس ندارد'}</small>
                    </div>
                </td>
                <td>
                    <div>
                        <div class="fw-bold">${purchase.referrer || 'بدون معرف'}</div>
                        <small class="text-muted">${purchase.referrer_phone || ''}</small>
                    </div>
                </td>
                <td>${purchase.manager || 'نامشخص'}</td>
                <td class="text-end">${parseInt(purchase.amount || 0).toLocaleString()} ریال</td>
                <td>
                    <span class="badge ${purchase.status === 'پرداخت شده' ? 'bg-success' : 'bg-warning'}">
                        ${purchase.status || 'نامشخص'}
                    </span>
                </td>
                <td class="text-muted">${purchase.date || 'نامشخص'}</td>
            </tr>
        `).join('');

        reportContent.innerHTML = `
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-shopping-cart"></i> خریدهای اخیر (${data.length} مورد)</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-dark">
                                <tr>
                                    <th>مشتری</th>
                                    <th>معرف</th>
                                    <th>منیجر</th>
                                    <th class="text-end">مبلغ</th>
                                    <th>وضعیت</th>
                                    <th>تاریخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${tableRows}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        `;
    }

    renderFinanceChart(data) {
        const reportContent = document.getElementById('report-content');
        
        if (!data || !data.labels || data.labels.length === 0) {
            reportContent.innerHTML = `
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-chart-line"></i> گردش مالی ماهانه</h5>
                    </div>
                    <div class="card-body text-center py-5">
                        <i class="fas fa-chart-line fa-3x text-muted mb-3"></i>
                        <p class="text-muted">هیچ داده مالی برای 6 ماه گذشته یافت نشد</p>
                    </div>
                </div>
            `;
            return;
        }
        
        reportContent.innerHTML = `
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-chart-line"></i> گردش مالی ماهانه</h5>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-3">
                            <div class="text-center">
                                <h6 class="text-muted">کل سفارشات</h6>
                                <h4 class="text-primary">${data.total_orders || 0}</h4>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h6 class="text-muted">کل درآمد</h6>
                                <h4 class="text-success">${parseInt(data.total_amount || 0).toLocaleString()} ریال</h4>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h6 class="text-muted">پرداخت شده</h6>
                                <h4 class="text-info">${parseInt(data.paid_amount || 0).toLocaleString()} ریال</h4>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="text-center">
                                <h6 class="text-muted">باقی‌مانده</h6>
                                <h4 class="text-warning">${parseInt(data.unpaid_amount || 0).toLocaleString()} ریال</h4>
                            </div>
                        </div>
                    </div>
                    <canvas id="financeChart" width="400" height="200"></canvas>
                </div>
            </div>
        `;

        // ایجاد نمودار با Chart.js
        setTimeout(() => {
            const ctx = document.getElementById('financeChart').getContext('2d');
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'درآمد ماهیانه (ریال)',
                        data: data.values,
                        backgroundColor: '#094251',
                        borderColor: '#094251',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return value.toLocaleString() + ' ریال';
                                }
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top'
                        }
                    }
                }
            });
        }, 100);
    }

    renderTopManagers(data) {
        const reportContent = document.getElementById('report-content');
        
        if (!data || data.length === 0) {
            reportContent.innerHTML = `
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-trophy"></i> رتبه‌بندی منیجرها</h5>
                    </div>
                    <div class="card-body text-center py-5">
                        <i class="fas fa-trophy fa-3x text-muted mb-3"></i>
                        <p class="text-muted">هیچ منیجری یافت نشد</p>
                    </div>
                </div>
            `;
            return;
        }
        
        const tableRows = data.map((manager, index) => `
            <tr>
                <td>
                    <div class="d-flex align-items-center">
                        <span class="rank-badge rank-${manager.rank}">${manager.rank}</span>
                        <span class="ms-2">${manager.manager || 'نامشخص'}</span>
                    </div>
                </td>
                <td class="text-center">${manager.sales_count || 0}</td>
                <td class="text-end">${parseInt(manager.total_amount || 0).toLocaleString()} ریال</td>
                <td class="text-end">${parseInt(manager.commission || 0).toLocaleString()} ریال</td>
                <td class="text-center">
                    <button class="btn-view-referrers" onclick="window.managerTabNav.viewReferrers(${manager.manager_id})" 
                            title="مشاهده معرف‌های ${manager.manager}">
                        <i class="fas fa-eye"></i> مشاهده معرف‌ها
                    </button>
                </td>
            </tr>
        `).join('');

        reportContent.innerHTML = `
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-trophy"></i> رتبه‌بندی منیجرها (${data.length} نفر)</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-dark">
                                <tr>
                                    <th>منیجر</th>
                                    <th class="text-center">تعداد فروش</th>
                                    <th class="text-end">مجموع فروش</th>
                                    <th class="text-end">کمیسیون</th>
                                    <th class="text-center">عملیات</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${tableRows}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        `;
    }

    async viewReferrers(managerId) {
        try {
            const response = await fetch(`/Manager/admin/ajax/get_reports.php?type=top_referrers&manager_id=${managerId}`);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            
            if (result.success) {
                this.showReferrersModal(result.data, managerId);
            } else {
                this.showAlert('warning', result.message || 'خطا در دریافت لیست معرف‌ها');
            }
            
        } catch (error) {
            console.error('Error loading referrers:', error);
            this.showAlert('danger', 'خطا در بارگذاری لیست معرف‌ها');
        }
    }

    showReferrersModal(referrers, managerId) {
        if (!referrers || referrers.length === 0) {
            this.showAlert('warning', 'هیچ معرفی برای این منیجر یافت نشد');
            return;
        }
        
        const tableRows = referrers.map((referrer, index) => `
            <tr>
                <td>
                    <div class="d-flex align-items-center">
                        <span class="rank-badge rank-${index + 1}">${index + 1}</span>
                        <div class="ms-2">
                            <div class="fw-bold">${referrer.referrer || 'نامشخص'}</div>
                            <small class="text-muted">${referrer.phone || 'شماره تماس ندارد'}</small>
                        </div>
                    </div>
                </td>
                <td class="text-center">${referrer.sale_count || 0}</td>
                <td class="text-end">${parseInt(referrer.total_amount || 0).toLocaleString()} ریال</td>
                <td class="text-end">${parseInt(referrer.total_commission || 0).toLocaleString()} ریال</td>
                <td class="text-center">
                    ${referrer.eligible_for_settlement ? 
                        (referrer.settled ? 
                            '<span class="badge bg-success">تسویه شده</span>' : 
                            `<button class="btn-settle" onclick="window.managerTabNav.settleReferrer(${referrer.id})" 
                                     title="تسویه ${parseInt(referrer.total_commission || 0).toLocaleString()} ریال">
                                <i class="fas fa-money-bill-wave"></i> تسویه
                             </button>`) : 
                        '<span class="badge bg-secondary">کمتر از حداقل</span>'
                    }
                </td>
            </tr>
        `).join('');

        const modalHtml = `
            <div class="modal fade" id="referrersModal" tabindex="-1" aria-labelledby="referrersModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-xl">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="referrersModalLabel">
                                <i class="fas fa-users"></i> لیست معرف‌های منیجر (${referrers.length} نفر)
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
                        </div>
                        <div class="modal-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>معرف</th>
                                            <th class="text-center">تعداد فروش</th>
                                            <th class="text-end">مبلغ کل</th>
                                            <th class="text-end">کمیسیون</th>
                                            <th class="text-center">وضعیت تسویه</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${tableRows}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بستن</button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // حذف مودال قبلی اگر وجود دارد
        const existingModal = document.getElementById('referrersModal');
        if (existingModal) {
            existingModal.remove();
        }

        // اضافه کردن مودال جدید
        document.body.insertAdjacentHTML('beforeend', modalHtml);

        // نمایش مودال
        const modal = new bootstrap.Modal(document.getElementById('referrersModal'));
        modal.show();

        // حذف مودال بعد از بسته شدن
        document.getElementById('referrersModal').addEventListener('hidden.bs.modal', function() {
            this.remove();
        });
    }

    async settleReferrer(referrerId) {
        if (!confirm('آیا از تسویه این معرف اطمینان دارید؟')) {
            return;
        }

        try {
            const formData = new FormData();
            formData.append('referrer_id', referrerId);
            
            // دریافت CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || 
                             window.csrf_token;

            const response = await fetch('/Manager/admin/ajax/settle.php', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'include',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                this.showAlert('success', result.message);
                // بستن مودال معرف‌ها
                const modal = bootstrap.Modal.getInstance(document.getElementById('referrersModal'));
                if (modal) {
                    modal.hide();
                }
                // رفرش لیست معرف‌ها
                setTimeout(() => {
                    this.viewReferrers(referrerId);
                }, 1000);
            } else {
                this.showAlert('danger', result.message || 'خطا در انجام تسویه');
            }

        } catch (error) {
            console.error('Error settling referrer:', error);
            this.showAlert('danger', 'خطا در انجام تسویه');
        }
    }

    showAlert(type, message) {
        const alertHtml = `
            <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;

        const contentDiv = document.getElementById('manager-content');
        contentDiv.insertAdjacentHTML('afterbegin', alertHtml);

        // حذف خودکار بعد از 5 ثانیه
        setTimeout(() => {
            const alert = contentDiv.querySelector('.alert');
            if (alert) {
                alert.remove();
            }
        }, 5000);
    }
    // تابع باز کردن مودال ویرایش تنظیمات کمیسیون
    openEditModal(key, currentValue) {
        // ذخیره کلید فعلی
        this.currentSettingKey = key;
        
        // تعیین نوع فیلد بر اساس کلید
        let inputField = '';
        if (key === 'system_active') {
            // برای وضعیت سیستم، toggle switch
            inputField = `
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="settingValue" 
                           ${currentValue == '1.00' ? 'checked' : ''}>
                    <label class="form-check-label" for="settingValue">
                        ${currentValue == '1.00' ? 'سیستم فعال است' : 'سیستم غیرفعال است'}
                    </label>
                </div>
            `;
        } else {
            // برای درصدها، فیلد عددی
            inputField = `
                <input type="number" class="form-control" id="settingValue" 
                       value="${currentValue}" step="0.01" min="0" max="100" required>
            `;
        }
        
        const modalHtml = `
            <div class="modal fade" id="editSettingModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">
                                <i class="fas fa-edit"></i> ویرایش مقدار
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <form id="editSettingForm">
                                <div class="mb-3">
                                    <label class="form-label">مقدار جدید:</label>
                                    ${inputField}
                                </div>
                                <input type="hidden" name="csrf_token" value="${window.csrf_token}">
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                            <button type="button" class="btn btn-primary" onclick="managerTabNav.submitEditSetting()">ذخیره تغییرات</button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        // حذف مودال قبلی اگر وجود دارد
        const existingModal = document.getElementById('editSettingModal');
        if (existingModal) {
            existingModal.remove();
        }
        
        // اضافه کردن مودال جدید
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        // نمایش مودال
        const modal = new bootstrap.Modal(document.getElementById('editSettingModal'));
        modal.show();
        
        // فوکوس روی فیلد مقدار (اگر checkbox نیست)
        if (key !== 'system_active') {
            setTimeout(() => {
                document.getElementById('settingValue').focus();
            }, 300);
        }
    }

    // تابع ارسال تغییرات تنظیمات
    async submitEditSetting() {
        let newValue;
        
        // تعیین مقدار بر اساس نوع فیلد
        if (this.currentSettingKey === 'system_active') {
            // برای checkbox، مقدار boolean را به string تبدیل کن
            newValue = document.getElementById('settingValue').checked ? '1.00' : '0.00';
        } else {
            // برای فیلدهای عددی
            newValue = document.getElementById('settingValue').value;
        }
        
        if (!newValue || !this.currentSettingKey) {
            this.showAlert('danger', 'لطفاً مقدار جدید را وارد کنید');
            return;
        }
        
        // دریافت CSRF token
        const csrfToken = this.getCurrentCSRFToken();
        
        try {
            const response = await fetch('/Manager/admin/ajax/update_setting.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                credentials: 'include',
                body: JSON.stringify({
                    key: this.currentSettingKey,
                    value: newValue,
                    csrf_token: csrfToken
                })
            });
            
            const result = await response.json();
            
            if (result.success) {
                // بستن مودال
                const modal = bootstrap.Modal.getInstance(document.getElementById('editSettingModal'));
                modal.hide();
                
                // نمایش پیام موفقیت
                this.showAlert('success', result.message);
                
                // بارگذاری مجدد تنظیمات
                this.loadContent('commission');
            } else {
                this.showAlert('danger', result.message);
            }
            
        } catch (error) {
            console.error('Error updating setting:', error);
            this.showAlert('danger', 'خطا در بروزرسانی تنظیمات');
        }
    }
}

// تابع سراسری برای باز کردن مودال ویرایش
function openEditModal(key, currentValue) {
    if (window.managerTabNav) {
        window.managerTabNav.openEditModal(key, currentValue);
    }
}

// مقداردهی اولیه
let managerTabNav;
document.addEventListener('DOMContentLoaded', function() {
    managerTabNav = new ManagerTabNavigation();
    window.managerTabNav = managerTabNav;
});

ManagerTabNavigation.prototype.bindReferrerActions = function() {
    const contentDiv = document.getElementById('manager-content');
    if (!contentDiv) return;

    contentDiv.querySelectorAll('.ref-edit-btn').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            const id = e.currentTarget.getAttribute('data-referrer-id');
            if (!id) return;
            try {
                const res = await fetch(`/Manager/admin/ajax/get_referrer.php?id=${id}`);
                const data = await res.json();
                document.getElementById('editReferrerId').value = data.id || id;
                document.getElementById('editRefName').value = data.name || '';
                document.getElementById('editRefPhone').value = data.phone || '';
                document.getElementById('editRefCode').value = data.referral_code || '';
                const m = new bootstrap.Modal(document.getElementById('editReferrerModal'));
                m.show();
            } catch (err) {
                this.showAlert('danger', 'خطا در دریافت اطلاعات معرف');
            }
        });
    });

    contentDiv.querySelectorAll('.ref-stats-btn').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            const id = e.currentTarget.getAttribute('data-referrer-id');
            if (!id) return;
            
            // نمایش مودال سفارشی با لودینگ
            const modal = document.getElementById('referrerStatsModal');
            modal.classList.add('show');
            
            try {
                const res = await fetch(`/Manager/admin/ajax/get_referrer_stats.php?id=${id}`);
                const data = await res.json();
                
                console.log('Referrer stats data:', data); // Debug
                
                // پر کردن اطلاعات اصلی
                document.getElementById('statsRefName').textContent = data.name || '-';
                document.getElementById('statsRefPhone').textContent = data.phone || '-';
                document.getElementById('statsRefTotalSales').textContent = (data.total_sales || 0);
                document.getElementById('statsLastSale').textContent = data.last_sale || '-';
                
                // نمایش زیرمجموعه‌ها
                const subList = document.getElementById('statsSubRefs');
                subList.innerHTML = '';
                
                if (data.sub_referrers && data.sub_referrers.length > 0) {
                    data.sub_referrers.forEach(sub => {
                        const item = document.createElement('div');
                        item.className = 'sub-item';
                        item.innerHTML = `
                            <div class="sub-info">
                                <div class="sub-name">${sub.name}</div>
                                <div class="sub-phone">${sub.phone}</div>
                            </div>
                            <div class="sub-sales">${sub.total_sales} فروش</div>
                        `;
                        subList.appendChild(item);
                    });
                } else {
                    subList.innerHTML = '<div style="text-align: center; color: #6c757d; padding: 20px;"><i class="fas fa-users"></i><p style="margin: 8px 0 0 0;">هیچ زیرمجموعه‌ای ثبت نشده</p></div>';
                }

                // نمایش مشتری‌های مرتبط
                const customersList = document.getElementById('statsCustomers');
                customersList.innerHTML = '';
                
                if (data.customers && data.customers.length > 0) {
                    data.customers.forEach(customer => {
                        const item = document.createElement('div');
                        item.className = 'customer-item';
                        const lastPurchase = customer.last_purchase ? 
                            new Date(customer.last_purchase).toLocaleDateString('fa-IR') : 'نامشخص';
                        item.innerHTML = `
                            <div class="customer-info">
                                <div class="customer-name">${customer.name}</div>
                                <div class="customer-phone">${customer.phone}</div>
                            </div>
                            <div class="customer-date">${lastPurchase}</div>
                        `;
                        customersList.appendChild(item);
                    });
                } else {
                    customersList.innerHTML = '<div style="text-align: center; color: #6c757d; padding: 40px;"><i class="fas fa-user-friends"></i><p style="margin: 8px 0 0 0;">هیچ مشتری مرتبطی یافت نشد</p></div>';
                }
                
            } catch (err) {
                this.showAlert('danger', 'خطا در دریافت آمار معرف');
                closeReferrerStatsModal();
            }
        });
    });
};

ManagerTabNavigation.prototype.saveReferrerChanges = async function() {
    const id = document.getElementById('editReferrerId').value;
    const name = document.getElementById('editRefName').value;
    const phone = document.getElementById('editRefPhone').value;
    const referralCode = document.getElementById('editRefCode').value;
    try {
        const form = new FormData();
        form.append('id', id);
        form.append('name', name);
        form.append('phone', phone);
        form.append('referral_code', referralCode);
        
        const csrfToken = this.getCurrentCSRFToken();
        
        const res = await fetch('/Manager/admin/ajax/update_referrer.php', { 
            method: 'POST', 
            headers: {
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
            body: form 
        });
        const json = await res.json().catch(() => ({}));
        if ((json && json.success) || (await res.text()) === 'OK') {
            const modalEl = document.getElementById('editReferrerModal');
            const modal = bootstrap.Modal.getInstance(modalEl);
            if (modal) modal.hide();
            this.loadContent('refers');
            this.showAlert('success', 'تغییرات با موفقیت ذخیره شد');
        } else {
            this.showAlert('danger', (json && json.message) || 'خطا در ذخیره تغییرات');
        }
    } catch (err) {
        this.showAlert('danger', 'خطا در ذخیره تغییرات');
    }
};

ManagerTabNavigation.prototype.showDeleteReferrerModal = function(referrerId) {
        // نمایش مودال تأیید حذف معرف
        const modalHtml = `
            <div class="modal fade" id="deleteReferrerModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">تأیید حذف معرف</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle"></i>
                                <strong>هشدار!</strong> این عمل قابل بازگشت نیست و تمام اطلاعات مربوط به این معرف پاک خواهد شد.
                            </div>
                            
                            <div class="mb-3">
                                <label for="deletePassword" class="form-label">
                                    <i class="fas fa-lock"></i> برای حذف، رمز تأیید را وارد کنید:
                                </label>
                                <input type="password" class="form-control" id="deletePassword" 
                                       placeholder="رمز تأیید را وارد کنید" autocomplete="off">
                                <div class="invalid-feedback" id="deletePasswordFeedback"></div>
                            </div>
                            
                            <input type="hidden" id="deleteReferrerId" value="${referrerId}">
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">انصراف</button>
                            <button type="button" class="btn btn-danger" onclick="managerTabNav.confirmDeleteReferrer()">
                                <i class="fas fa-trash"></i> حذف معرف
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // حذف مودال قبلی اگر وجود دارد
        const existingModal = document.getElementById('deleteReferrerModal');
        if (existingModal) {
            existingModal.remove();
        }

        // اضافه کردن مودال جدید
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        // نمایش مودال
        const modal = new bootstrap.Modal(document.getElementById('deleteReferrerModal'));
        modal.show();
        
        // فوکوس روی فیلد رمز بعد از نمایش مودال
        setTimeout(() => {
            document.getElementById('deletePassword').focus();
        }, 300);
        
        // امکان فشردن Enter برای تأیید
        document.getElementById('deletePassword').addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                this.confirmDeleteReferrer();
            }
        });
};

ManagerTabNavigation.prototype.confirmDeleteReferrer = async function() {
        const referrerId = document.getElementById('deleteReferrerId').value;
        const password = document.getElementById('deletePassword').value;
        const passwordInput = document.getElementById('deletePassword');
        const feedback = document.getElementById('deletePasswordFeedback');
        
        // بررسی رمز تأیید
        if (!password || password.trim() === '') {
            passwordInput.classList.add('is-invalid');
            feedback.textContent = 'رمز تأیید الزامی است';
            return;
        }
        
        // بررسی صحت رمز تأیید (هشتاد و پنج)
        if (password !== '0085') {
            passwordInput.classList.add('is-invalid');
            feedback.textContent = 'رمز تأیید اشتباه است';
            return;
        }
        
        // حذف کلاس خطا
        passwordInput.classList.remove('is-invalid');
        
        try {
            const response = await fetch('/ajax/delete_referrer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.getCurrentCSRFToken(),
                },
                credentials: 'include',
                body: JSON.stringify({
                    referrer_id: referrerId
                })
            });

            const result = await response.json();

            if (result.success) {
                // بستن مودال
                const modal = bootstrap.Modal.getInstance(document.getElementById('deleteReferrerModal'));
                modal.hide();

                // نمایش پیام موفقیت
                this.showAlert('success', result.message);

                // بارگذاری مجدد لیست معرف‌ها
                this.loadContent('refers');
            } else {
                this.showAlert('danger', result.message);
            }

        } catch (error) {
            console.error('Error deleting referrer:', error);
            this.showAlert('danger', 'خطا در حذف معرف');
        }
};

// متدهای مربوط به تسویه حساب
ManagerTabNavigation.prototype.formatCurrency = function(amount) {
    return new Intl.NumberFormat('fa-IR').format(amount) + ' ریال';
};

ManagerTabNavigation.prototype.showUserDetails = async function(userId) {
    try {
        const response = await fetch(`/Manager/admin/ajax/get_user_settlement_details.php?user_id=${userId}`);
        const result = await response.json();
        
        if (result.success) {
            this.showUserDetailsModal(result.data);
        } else {
            this.showAlert('danger', result.error || 'خطا در دریافت جزئیات');
        }
    } catch (error) {
        console.error('Error loading user details:', error);
        this.showAlert('danger', 'خطا در دریافت جزئیات کاربر');
    }
};

ManagerTabNavigation.prototype.showUserDetailsModal = function(data) {
    const modalHtml = `
        <div class="modal fade" id="userDetailsModal" tabindex="-1">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fas fa-user"></i> جزئیات کاربر: ${data.user.name}
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="info-card">
                                    <h6><i class="fas fa-user"></i> اطلاعات کاربر</h6>
                                    <p><strong>نام:</strong> ${data.user.name}</p>
                                    <p><strong>شماره تماس:</strong> ${data.user.phone}</p>
                                    <p><strong>نقش:</strong> ${data.user.role === 'manager' ? 'منیجر' : 'معرف'}</p>
                                    <p><strong>موجودی:</strong> ${this.formatCurrency(data.user.balance)}</p>
                                    <p><strong>فروش در انتظار:</strong> ${data.user.pending_sales_count || 0} نفر</p>
                                    <p><strong>پیشنهاد تسویه:</strong> ${data.user.default_settle_count || 0} نفر</p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-card">
                                    <h6><i class="fas fa-chart-bar"></i> آمار کلی</h6>
                                    <p><strong>تعداد معرف‌ها:</strong> ${data.stats.total_referrers}</p>
                                    <p><strong>تعداد فاکتورها:</strong> ${data.stats.total_invoices}</p>
                                    <p><strong>مجموع فروش:</strong> ${this.formatCurrency(data.stats.total_sales)}</p>
                                    <p><strong>کمیسیون:</strong> ${this.formatCurrency(data.stats.total_commission)}</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row mt-4">
                            <div class="col-md-6">
                                <div class="info-card">
                                    <h6><i class="fas fa-users"></i> معرف‌ها</h6>
                                    <div class="table-responsive">
                                        <table class="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>نام معرف</th>
                                                    <th>شماره تماس</th>
                                                    <th>تعداد فاکتور</th>
                                                    <th>مجموع فروش</th>
                                                    <th>کمیسیون</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                ${data.referrers && data.referrers.length > 0 ? data.referrers.map(ref => `
                                                    <tr>
                                                        <td>${ref.name}</td>
                                                        <td>${ref.phone}</td>
                                                        <td>${ref.invoices_count}</td>
                                                        <td>${this.formatCurrency(ref.total_sales)}</td>
                                                        <td>${this.formatCurrency(ref.commission)}</td>
                                                    </tr>
                                                `).join('') : '<tr><td colspan="5" class="text-center text-muted">هیچ معرفی ثبت نشده</td></tr>'}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="info-card">
                                    <h6><i class="fas fa-shopping-cart"></i> فاکتورهای اخیر (${data.recent_sales ? data.recent_sales.length : 0} مورد)</h6>
                                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                                        <table class="table table-sm table-hover">
                                            <thead>
                                                <tr>
                                                    <th>شماره فاکتور</th>
                                                    <th>مشتری</th>
                                                    <th>نوع فروش</th>
                                                    <th>مبلغ نهایی</th>
                                                    <th>تاریخ</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                ${data.recent_sales && data.recent_sales.length > 0 ? data.recent_sales.map(sale => `
                                                    <tr>
                                                        <td><strong>#${sale.invoice_number || sale.id}</strong></td>
                                                        <td>
                                                            <div style="font-size: 0.9em;">
                                                                <div style="font-weight: 600;">${sale.customer_name || 'نامشخص'}</div>
                                                                ${sale.customer_phone ? '<div style="color: #666; font-size: 0.85em;">' + sale.customer_phone + '</div>' : ''}
                                                            </div>
                                                        </td>
                                                        <td>
                                                            ${sale.referrer_name ? '<span style="font-size: 0.85em;">' + sale.referrer_name + '</span>' : '<span style="color: #999;">-</span>'}
                                                        </td>
                                                        <td style="font-weight: 600; color: #4CAF50;">
                                                            ${this.formatCurrency(sale.final_amount || sale.total_amount || 0)}
                                                        </td>
                                                        <td style="font-size: 0.85em; color: #666;">
                                                            ${sale.created_at_jalali || sale.created_at || '-'}
                                                        </td>
                                                    </tr>
                                                `).join('') : '<tr><td colspan="5" class="text-center text-muted">هیچ فاکتوری ثبت نشده</td></tr>'}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">بستن</button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // حذف modal قبلی اگر وجود دارد
    const existingModal = document.getElementById('userDetailsModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // اضافه کردن modal جدید
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    
    // نمایش modal
    const modal = new bootstrap.Modal(document.getElementById('userDetailsModal'));
    modal.show();
};

ManagerTabNavigation.prototype.settleUser = async function(userId, userName, balance, pendingCount, suggestedCount) {
    if (!pendingCount || pendingCount <= 0) {
        this.showAlert('danger', 'هیچ فروش در انتظاری برای این کاربر ثبت نشده است.');
        return;
    }
    
    const defaultCount = suggestedCount && suggestedCount > 0 ? suggestedCount : pendingCount;
    const countInput = prompt(`تعداد فروش مورد نظر برای تسویه ${userName} را وارد کنید (در انتظار: ${pendingCount})`, defaultCount);
    if (countInput === null) {
        return;
    }
    
    const settleCount = parseInt(countInput, 10);
    if (isNaN(settleCount) || settleCount <= 0) {
        this.showAlert('danger', 'تعداد وارد شده معتبر نیست.');
        return;
    }
    
    if (settleCount > pendingCount) {
        this.showAlert('danger', 'تعداد وارد شده بیشتر از فروش‌های در انتظار است.');
        return;
    }
    
    const estimatedAmount = pendingCount > 0 ? Math.round((balance / pendingCount) * settleCount) : 0;
    if (!confirm(`تسویه ${settleCount} فروش (تقریباً ${this.formatCurrency(estimatedAmount)}) برای ${userName} انجام شود؟`)) {
        return;
    }
    
    const note = prompt('یادداشت (اختیاری):', '');
    
    try {
        const formData = new FormData();
        formData.append('user_id', userId);
        formData.append('note', note || '');
        formData.append('settle_count', settleCount);
        formData.append('csrf_token', this.getCurrentCSRFToken());
        
        const response = await fetch('/Manager/admin/ajax/process_settlement.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            this.showAlert('success', `تسویه ${settleCount} فروش برای ${userName} ثبت شد`);
            this.loadContent('settlement');
        } else {
            this.showAlert('danger', result.error || 'خطا در تسویه حساب');
        }
    } catch (error) {
        console.error('Error processing settlement:', error);
        this.showAlert('danger', 'خطا در پردازش تسویه حساب');
    }
};

// hook into initContentEvents to bind after loading referrers
(function(orig){
    ManagerTabNavigation.prototype.initContentEvents = function(){
        orig.call(this);
        this.bindReferrerActions();
    };
})(ManagerTabNavigation.prototype.initContentEvents);