<?php
/**
 * تابع تبدیل تاریخ میلادی به شمسی
 */
function gregorianToJalali($date) {
    // اگر تاریخ خالی است
    if (empty($date) || $date === '0000-00-00 00:00:00') {
        return 'نامشخص';
    }
    
    // تبدیل به timestamp
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return 'نامشخص';
    }
    
    // استخراج سال، ماه و روز میلادی
    $year = date('Y', $timestamp);
    $month = date('n', $timestamp);
    $day = date('j', $timestamp);
    $hour = date('H', $timestamp);
    $minute = date('i', $timestamp);
    
    // تبدیل به شمسی
    $jalali = gregorianToJalaliDate($year, $month, $day);
    
    // فرمت نهایی
    return $jalali['year'] . '/' . 
           str_pad($jalali['month'], 2, '0', STR_PAD_LEFT) . '/' . 
           str_pad($jalali['day'], 2, '0', STR_PAD_LEFT) . 
           ' ' . $hour . ':' . $minute;
}

/**
 * تابع تبدیل تاریخ میلادی به شمسی (بدون ساعت)
 */
function gregorianToJalaliDateOnly($date) {
    // اگر تاریخ خالی است
    if (empty($date) || $date === '0000-00-00 00:00:00') {
        return 'نامشخص';
    }
    
    // تبدیل به timestamp
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return 'نامشخص';
    }
    
    // استخراج سال، ماه و روز میلادی
    $year = date('Y', $timestamp);
    $month = date('n', $timestamp);
    $day = date('j', $timestamp);
    
    // تبدیل به شمسی
    $jalali = gregorianToJalaliDate($year, $month, $day);
    
    // فرمت نهایی
    return $jalali['year'] . '/' . 
           str_pad($jalali['month'], 2, '0', STR_PAD_LEFT) . '/' . 
           str_pad($jalali['day'], 2, '0', STR_PAD_LEFT);
}

/**
 * تابع اصلی تبدیل میلادی به شمسی
 */
function gregorianToJalaliDate($gYear, $gMonth, $gDay) {
    $gDaysInMonth = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $jDaysInMonth = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
    $gy = $gYear - 1600;
    $gm = $gMonth - 1;
    $gd = $gDay - 1;
    
    $gDayNo = 365 * $gy + floor(($gy + 3) / 4) - floor(($gy + 99) / 100) + floor(($gy + 399) / 400) - 80 + $gd;
    
    for ($i = 0; $i < $gm; ++$i) {
        $gDayNo += $gDaysInMonth[$i];
    }
    
    if ($gm > 1 && (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0))) {
        $gDayNo++;
    }
    
    $jDayNo = $gDayNo - 79;
    $jNp = floor($jDayNo / 12053);
    $jDayNo = $jDayNo % 12053;
    
    $jy = 979 + 33 * $jNp + 4 * floor($jDayNo / 1461);
    $jDayNo %= 1461;
    
    if ($jDayNo >= 366) {
        $jy += floor(($jDayNo - 1) / 365);
        $jDayNo = ($jDayNo - 1) % 365;
    }
    
    for ($i = 0; $i < 11 && $jDayNo >= $jDaysInMonth[$i]; ++$i) {
        $jDayNo -= $jDaysInMonth[$i];
    }
    
    $jm = $i + 1;
    $jd = $jDayNo + 1;
    
    return array('year' => $jy, 'month' => $jm, 'day' => $jd);
}

/**
 * تابع تبدیل تاریخ شمسی به میلادی
 */
function jalaliToGregorian($jYear, $jMonth, $jDay) {
    $gDaysInMonth = array(31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $jDaysInMonth = array(31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29);
    
    $jy = $jYear - 979;
    $jm = $jMonth - 1;
    $jd = $jDay - 1;
    
    $jDayNo = 365 * $jy + floor($jy / 33) * 8 + floor(($jy % 33 + 3) / 4);
    
    for ($i = 0; $i < $jm; ++$i) {
        $jDayNo += $jDaysInMonth[$i];
    }
    
    $jDayNo += $jd;
    
    $gDayNo = $jDayNo + 79;
    
    $gy = 1600 + 400 * floor($gDayNo / 146097);
    $gDayNo %= 146097;
    
    $leap = true;
    if ($gDayNo >= 36525) {
        $gDayNo--;
        $gy += 100 * floor($gDayNo / 36524);
        $gDayNo %= 36524;
        
        if ($gDayNo >= 365) {
            $gDayNo++;
        } else {
            $leap = false;
        }
    }
    
    $gy += 4 * floor($gDayNo / 1461);
    $gDayNo %= 1461;
    
    if ($gDayNo >= 366) {
        $leap = false;
        $gDayNo--;
        $gy += floor($gDayNo / 365);
        $gDayNo %= 365;
    }
    
    for ($i = 0; $i < 11 && $gDayNo >= $gDaysInMonth[$i]; ++$i) {
        $gDayNo -= $gDaysInMonth[$i];
    }
    
    $gm = $i + 1;
    $gd = $gDayNo + 1;
    
    return array('year' => $gy, 'month' => $gm, 'day' => $gd);
}

/**
 * تبدیل تاریخ شمسی (رشته Y/m/d) به میلادی برای دیتابیس
 */
function jalaliToGregorianDate($jalaliDate) {
    if (empty($jalaliDate)) {
        return null;
    }
    
    // استخراج اجزای تاریخ شمسی
    if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $jalaliDate, $matches)) {
        $jYear = (int)$matches[1];
        $jMonth = (int)$matches[2];
        $jDay = (int)$matches[3];
        
        // تبدیل به میلادی
        $gregorian = jalaliToGregorian($jYear, $jMonth, $jDay);
        
        // فرمت YYYY-MM-DD برای دیتابیس
        return sprintf('%04d-%02d-%02d', $gregorian['year'], $gregorian['month'], $gregorian['day']);
    }
    
    return null;
}
?>
