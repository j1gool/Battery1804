<?php

use Morilog\Jalali\Jalalian;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AccountingReportService
{
    private $reportDir;
    private $headers = [
        'مبدا',
        'نام مشتری',
        'شماره تماس',
        'کل',
        'قیمت پرداختی',
        'باطری جدید',
        'فرسوده',
        'مبلغ فرسوده',
        'نقد',
        'کارت به کارت',
        'کارتخوان',
        'تعداد چک',
        'م.چک 1',
        'س.چک 1',
        'م.چک 2',
        'س.چک 2',
        'م.چک 3',
        'س.چک 3',
        'م.چک 4',
        'س.چک 4',
        'مبلغ چک 5',
        'سریال چک 5',
        'نسیه (توضیحات)',
        'تاریخ',
    ];
    private $columnPixelWidths = [
        'A' => 35,   // مبدا (Origin/Mabda)
        'B' => 120,  // نام مشتری (Customer Name)
        'C' => 100,  // شماره تماس (Phone)
        'D' => 100,  // کل (Total/Kol) - Price Rule
        'E' => 100,  // قیمت پرداختی (Paid Price) - Price Rule
        'F' => 80,   // باطری جدید (New Battery)
        'G' => 50,   // فرسوده (Old Battery)
        'H' => 100,  // مبلغ فرسوده (Old Price) - Price Rule
        'I' => 100,  // نقد (Cash) - Price Rule
        'J' => 100,  // کارت به کارت (Card-to-Card) - Price Rule
        'K' => 100,  // کارتخوان (POS) - Price Rule
        'L' => 40,   // تعداد چک (Check Count)
        'M' => 100,  // م.چک 1 (Check Amt 1) - Price Rule
        'N' => 60,   // س.چک 1 (Check Srl 1) - Serial Rule
        'O' => 100,  // م.چک 2 (Check Amt 2) - Price Rule
        'P' => 60,   // س.چک 2 (Check Srl 2) - Serial Rule
        'Q' => 100,  // م.چک 3 (Check Amt 3) - Price Rule
        'R' => 60,   // س.چک 3 (Check Srl 3) - Serial Rule
        'S' => 100,  // م.چک 4 (Check Amt 4) - Price Rule
        'T' => 60,   // س.چک 4 (Check Srl 4) - Serial Rule
        'U' => 100,  // مبلغ چک 5 (Check Amt 5) - Price Rule
        'V' => 60,   // سریال چک 5 (Check Srl 5) - Serial Rule
        'W' => 130,  // نسیه (توضیحات) (Description)
        'X' => 90,   // تاریخ (Date)
    ];

    public function __construct()
    {
        $this->reportDir = REPORTS_PATH;
    }

    public function build(array $invoices, ?string $fileName = null): string
    {
        if (!is_dir($this->reportDir)) {
            mkdir($this->reportDir, 0755, true);
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('گزارش فاکتورها');
        $sheet->setRightToLeft(true);

        $sheet->fromArray($this->headers, null, 'A1');
        $headerRange = 'A1:X1'; // تا ستون X (24 ستون)
        $sheet->getStyle($headerRange)->getFont()->setBold(true);
        $sheet->getStyle($headerRange)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFF2F2F2');
        $sheet->getStyle($headerRange)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $row = 2;
        foreach ($invoices as $invoice) {
            // Column A: مبدا (Source)
            $sheet->setCellValue("A{$row}", $invoice['source'] === 'P' ? 'پ' : 'ح');
            
            // Column B: نام مشتری (Customer Name)
            $sheet->setCellValue("B{$row}", $invoice['customer_name']);
            
            // Column C: شماره تماس (Phone)
            $sheet->setCellValue("C{$row}", $invoice['phone']);
            
            // Column D: کل (Total - بدون تخفیف و بدون کسر باطری فرسوده)
            $itemsTotal = (int)($invoice['items_total'] ?? 0);
            if ($itemsTotal == 0) {
                // برای فاکتورهای قدیمی: total_amount + discount_amount + battery_old_price
                $totalAmount = (int)($invoice['total_amount'] ?? 0);
                $discountAmount = (int)($invoice['discount_amount'] ?? 0);
                $batteryOldPrice = (int)($invoice['battery_old_price'] ?? 0);
                $itemsTotal = $totalAmount + $discountAmount + $batteryOldPrice;
            }
            $sheet->setCellValue("D{$row}", $itemsTotal);
            
            // Column E: قیمت پرداختی (Paid Price)
            $paymentCash = (int)($invoice['payment_cash'] ?? 0);
            if (isset($invoice['total_paid_amount']) && $invoice['total_paid_amount'] > 0) {
                // از پیک آمده - مجموع همه روش‌های پرداخت
                $totalPaid = (int)($invoice['total_paid_amount']);
            } else {
                // محاسبه سنتی: payment_cash + payment_card + payment_check + payment_credit
                $paymentCard = (int)($invoice['payment_card'] ?? 0);
                $paymentCheck = (int)($invoice['payment_check'] ?? 0);
                $paymentCredit = (int)($invoice['payment_credit'] ?? 0);
                $totalPaid = $paymentCash + $paymentCard + $paymentCheck + $paymentCredit;
            }
            $sheet->setCellValue("E{$row}", $totalPaid);
            
            // Column F: باطری جدید (New Battery)
            $sheet->setCellValue("F{$row}", $invoice['battery_new_amps']);
            
            // Column G: فرسوده (Old Battery)
            $sheet->setCellValue("G{$row}", $invoice['battery_old_amps']);
            
            // Column H: مبلغ فرسوده (Old Battery Price) - MOVED HERE
            $usedTotal = (int)($invoice['used_total'] ?? 0);
            if ($usedTotal == 0) {
                $usedTotal = (int)($invoice['battery_old_price'] ?? 0);
            }
            $sheet->setCellValue("H{$row}", $usedTotal);
            
            // Column I: نقد (Cash)
            $sheet->setCellValue("I{$row}", $paymentCash);
            
            // Column J: کارت به کارت (Card to Card)
            $sheet->setCellValue("J{$row}", (int)$invoice['payment_card_to_card']);
            
            // Column K: کارتخوان (POS)
            $sheet->setCellValue("K{$row}", (int)$invoice['payment_pos']);
            
            // Column L: تعداد چک (Cheque Count)
            $cheques = $invoice['cheques_data'] ?? [];
            $chequeCount = count($cheques);
            $sheet->setCellValue("L{$row}", $chequeCount);
            
            // Columns M-V: چک‌ها (5 cheques: M-N, O-P, Q-R, S-T, U-V)
            $chequeColumns = [
                ['M', 'N'], // چک 1: مبلغ M, سریال N
                ['O', 'P'], // چک 2: مبلغ O, سریال P
                ['Q', 'R'], // چک 3: مبلغ Q, سریال R
                ['S', 'T'], // چک 4: مبلغ S, سریال T
                ['U', 'V'], // چک 5: مبلغ U, سریال V
            ];
            
            for ($i = 0; $i < 5; $i++) {
                $colAmount = $chequeColumns[$i][0];
                $colSerial = $chequeColumns[$i][1];
                
                if (isset($cheques[$i])) {
                    $sheet->setCellValue("{$colAmount}{$row}", (int)$cheques[$i]['amount']);
                    $sheet->setCellValue("{$colSerial}{$row}", $cheques[$i]['serial']);
                } else {
                    $sheet->setCellValue("{$colAmount}{$row}", '');
                    $sheet->setCellValue("{$colSerial}{$row}", '');
                }
            }
            
            // Column W: نسیه (توضیحات) - Clean Description/Credit
            $creditNote = $this->cleanCreditNote($invoice['payment_credit_note'] ?? '');
            $sheet->setCellValue("W{$row}", $creditNote);
            
            // Column X: تاریخ (Date)
            $sheet->setCellValue("X{$row}", $this->formatJalali($invoice['date_gregorian']));
            
            $row++;
        }

        // فرمت عددی برای مبالغ
        $sheet->getStyle("D2:E{$row}") // کل، قیمت پرداختی
            ->getNumberFormat()
            ->setFormatCode('#,##0');
        
        $sheet->getStyle("H2:H{$row}") // مبلغ فرسوده
            ->getNumberFormat()
            ->setFormatCode('#,##0');
        
        $sheet->getStyle("I2:K{$row}") // نقد، کارت به کارت، کارتخوان
            ->getNumberFormat()
            ->setFormatCode('#,##0');
        
        // فرمت عددی برای مبلغ چک‌ها
        $chequeAmountColumns = ['M', 'O', 'Q', 'S', 'U'];
        foreach ($chequeAmountColumns as $col) {
            $sheet->getStyle("{$col}2:{$col}{$row}")
                ->getNumberFormat()
                ->setFormatCode('#,##0');
        }

        // اعمال استایل به کل جدول (حاشیه و تراز)
        $lastRow = $row - 1; // آخرین ردیف داده (بدون ردیف خالی)
        $fullRange = "A1:X{$lastRow}";
        
        // اعمال حاشیه نازک به همه سلول‌ها (داخل و خارج)
        $sheet->getStyle($fullRange)->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);
        
        // اعمال تراز مرکزی (افقی و عمودی) به همه سلول‌ها
        $sheet->getStyle($fullRange)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $this->applyColumnDimensions($sheet);

        $fileName = $fileName ?: ('invoices_' . date('Ymd_His') . '.xlsx');
        $filePath = rtrim($this->reportDir, '/\\') . DIRECTORY_SEPARATOR . $fileName;
        (new Xlsx($spreadsheet))->save($filePath);

        return $filePath;
    }

    private function formatJalali(string $date): string
    {
        try {
            $carbon = new DateTime($date);
            return Jalalian::fromDateTime($carbon)->format('Y/m/d');
        } catch (Throwable $e) {
            return $date;
        }
    }

    private function applyColumnDimensions($sheet): void
    {
        $allColumns = range('A', 'X'); // تا ستون X (24 ستون)
        foreach ($allColumns as $columnID) {
            if (isset($this->columnPixelWidths[$columnID])) {
                // استفاده از عرض‌های تعریف شده در $columnPixelWidths
                $sheet->getColumnDimension($columnID)
                    ->setWidth($this->pixelsToExcelWidth($this->columnPixelWidths[$columnID]));
            } else {
                // Fallback: اگر ستونی در آرایه تعریف نشده باشد، از auto-size استفاده می‌کنیم
                $sheet->getColumnDimension($columnID)->setAutoSize(true);
            }
        }
    }

    private function pixelsToExcelWidth(int $pixels): float
    {
        $adjusted = max(0, $pixels - 5);
        return round($adjusted / 7, 2);
    }

    /**
     * Clean credit note by removing system-generated text
     * Removes patterns like "سفارش از سیستم پیک..." or bracketed codes
     * 
     * @param string|null $creditNote
     * @return string
     */
    private function cleanCreditNote(?string $creditNote): string
    {
        if (empty($creditNote)) {
            return '';
        }

        $cleaned = trim($creditNote);
        
        // Remove system text starting with "سفارش از سیستم پیک"
        // Pattern: "سفارش از سیستم پیک" followed by anything until " - " or end of string
        $cleaned = preg_replace('/سفارش از سیستم پیک.*?( - |$)/u', '', $cleaned);
        
        // Remove bracketed patterns like [سفارش پیک: ...] or [کد سفارش: ...]
        $cleaned = preg_replace('/\[.*?سفارش.*?پیک.*?\].*?( - |$)/u', '', $cleaned);
        $cleaned = preg_replace('/\[.*?کد.*?سفارش.*?\].*?( - |$)/u', '', $cleaned);
        
        // Remove any remaining " - " at the start
        $cleaned = preg_replace('/^\s*-\s*/u', '', $cleaned);
        
        // Clean up multiple spaces
        $cleaned = preg_replace('/\s+/u', ' ', $cleaned);
        
        return trim($cleaned);
    }
}

