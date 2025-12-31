<?php
/**
 * Simple Rate Limiter
 * محدود کردن تعداد درخواست‌ها برای جلوگیری از سوء استفاده
 */

class RateLimiter {
    private $cacheDir;
    private $maxRequests;
    private $timeWindow;
    
    public function __construct($maxRequests = 100, $timeWindow = 3600) {
        $this->cacheDir = dirname(__DIR__) . '/logs/rate_limit';
        $this->maxRequests = $maxRequests;
        $this->timeWindow = $timeWindow;
        
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0755, true);
        }
    }
    
    /**
     * بررسی rate limit برای یک IP
     */
    public function check($identifier) {
        $file = $this->cacheDir . '/' . md5($identifier) . '.json';
        $now = time();
        
        // خواندن داده‌های قبلی
        if (file_exists($file)) {
            $data = json_decode(file_get_contents($file), true);
            
            // پاک کردن درخواست‌های قدیمی
            $data['requests'] = array_filter($data['requests'], function($timestamp) use ($now) {
                return $timestamp > ($now - $this->timeWindow);
            });
        } else {
            $data = ['requests' => []];
        }
        
        // بررسی تعداد درخواست‌ها
        if (count($data['requests']) >= $this->maxRequests) {
            return [
                'allowed' => false,
                'current' => count($data['requests']),
                'limit' => $this->maxRequests,
                'reset_at' => min($data['requests']) + $this->timeWindow
            ];
        }
        
        // اضافه کردن درخواست جدید
        $data['requests'][] = $now;
        file_put_contents($file, json_encode($data), LOCK_EX);
        
        return [
            'allowed' => true,
            'current' => count($data['requests']),
            'limit' => $this->maxRequests,
            'remaining' => $this->maxRequests - count($data['requests'])
        ];
    }
    
    /**
     * پاک کردن داده‌های قدیمی (cleanup)
     */
    public function cleanup() {
        $files = glob($this->cacheDir . '/*.json');
        $now = time();
        $cleaned = 0;
        
        foreach ($files as $file) {
            if (($now - filemtime($file)) > $this->timeWindow) {
                unlink($file);
                $cleaned++;
            }
        }
        
        return $cleaned;
    }
}

