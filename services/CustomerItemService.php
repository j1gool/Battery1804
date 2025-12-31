<?php

class CustomerItemService
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Persist the provided product rows for a customer (invoice).
     * Existing rows are removed prior to insertion to simplify syncing.
     *
     * @param int   $customerId
     * @param array $items
     */
    public function saveItems(int $customerId, array $items, bool $alreadyNormalized = false): void
    {
        $this->db->query("DELETE FROM customer_items WHERE customer_id = :id", ['id' => $customerId]);

        $normalizedItems = $alreadyNormalized ? $items : $this->normalizeItems($items);

        if (empty($normalizedItems)) {
            return;
        }

        $sql = "INSERT INTO customer_items 
            (customer_id, item_name, ampere, warranty_date, serial_number, price, quantity) 
            VALUES (:customer_id, :item_name, :ampere, :warranty_date, :serial, :price, :qty)";

        foreach ($normalizedItems as $normalized) {
            $this->db->query($sql, [
                'customer_id' => $customerId,
                'item_name' => $normalized['item_name'],
                'ampere' => $normalized['ampere'],
                'warranty_date' => $normalized['warranty_date'],
                'serial' => $normalized['serial_number'],
                'price' => $normalized['price'],
                'qty' => $normalized['quantity'],
            ]);
        }
    }

    public function saveUsedBatteries(int $customerId, array $records, bool $alreadyNormalized = false): void
    {
        $this->db->query("DELETE FROM customer_used_batteries WHERE customer_id = :id", ['id' => $customerId]);

        $normalizedRecords = $alreadyNormalized ? $records : $this->normalizeUsedBatteries($records);

        if (empty($normalizedRecords)) {
            return;
        }

        $sql = "INSERT INTO customer_used_batteries (customer_id, ampere, rate_per_amp, price) 
                VALUES (:customer_id, :ampere, :rate_per_amp, :price)";

        foreach ($normalizedRecords as $normalized) {
            $this->db->query($sql, [
                'customer_id' => $customerId,
                'ampere' => $normalized['ampere'],
                'rate_per_amp' => $normalized['rate_per_amp'],
                'price' => $normalized['price'],
            ]);
        }
    }

    public function getItemsByCustomerIds(array $customerIds): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($customerIds), '?'));
        $sql = "SELECT * FROM customer_items WHERE customer_id IN ({$placeholders}) ORDER BY id ASC";
        $this->db->query($sql, $customerIds);
        $rows = $this->db->getAll() ?: [];

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['customer_id']][] = $row;
        }
        return $grouped;
    }

    public function getUsedBatteriesByCustomerIds(array $customerIds): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($customerIds), '?'));
        $sql = "SELECT * FROM customer_used_batteries WHERE customer_id IN ({$placeholders}) ORDER BY id ASC";
        $this->db->query($sql, $customerIds);
        $rows = $this->db->getAll() ?: [];

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['customer_id']][] = $row;
        }
        return $grouped;
    }

    public function calculateTotals(array $items, array $usedBatteries): array
    {
        $itemsTotal = 0;
        foreach ($items as $item) {
            $itemsTotal += (int)$item['price'] * max(1, (int)$item['quantity']);
        }

        $usedTotal = 0;
        foreach ($usedBatteries as $battery) {
            $usedTotal += (int)$battery['price'];
        }

        // Allow negative totals (credit/bostankar scenario - company owes customer)
        $payable = $itemsTotal - $usedTotal;

        return [
            'items_total' => $itemsTotal,
            'used_total' => $usedTotal,
            'payable_total' => $payable,
        ];
    }

    public function normalizeItems(array $items): array
    {
        $normalized = [];
        foreach ($items as $item) {
            $row = $this->normalizeItem($item);
            if ($row !== null) {
                $normalized[] = $row;
            }
        }
        return $normalized;
    }

    public function normalizeUsedBatteries(array $records): array
    {
        $normalized = [];
        foreach ($records as $record) {
            $row = $this->normalizeUsedBattery($record);
            if ($row !== null) {
                $normalized[] = $row;
            }
        }
        return $normalized;
    }

    private function normalizeItem(array $item): ?array
    {
        $name = trim((string)($item['item_name'] ?? $item['name'] ?? ''));
        $price = (int)preg_replace('/[^0-9]/', '', (string)($item['price'] ?? '0'));

        if ($name === '' && $price <= 0) {
            return null;
        }

        return [
            'item_name' => $name === '' ? 'بدون عنوان' : $name,
            'ampere' => $this->sanitizeText($item['ampere'] ?? null),
            'warranty_date' => $this->sanitizeText($item['warranty_date'] ?? null),
            'serial_number' => $this->sanitizeText($item['serial_number'] ?? null),
            'price' => $price,
            'quantity' => max(1, (int)($item['quantity'] ?? 1)),
        ];
    }

    private function normalizeUsedBattery(array $record): ?array
    {
        $ampere = $this->sanitizeText($record['ampere'] ?? null);
        // Price is now manually entered - use it directly (can be 0)
        $price = (int)preg_replace('/[^0-9]/', '', (string)($record['price'] ?? '0'));

        // Legacy support: if rate_per_amp is provided and price is 0, calculate from it
        // (for backward compatibility with old data)
        if ($price <= 0 && isset($record['rate_per_amp'])) {
            $ratePerAmpTomans = (int)preg_replace('/[^0-9]/', '', (string)($record['rate_per_amp'] ?? '0'));
            $ratePerAmp = $ratePerAmpTomans > 0 ? $ratePerAmpTomans * 10 : 0;
            if ($ampere && $ratePerAmp > 0) {
                $ampNum = (int)preg_replace('/[^0-9]/', '', (string)$ampere);
                $price = $ampNum * $ratePerAmp;
            }
        }

        // Allow records with just ampere or just price (price can be 0)
        if ($ampere === null && $price <= 0) {
            return null;
        }

        return [
            'ampere' => $ampere,
            'rate_per_amp' => 0, // No longer used - price is manually entered
            'price' => $price,
        ];
    }

    private function sanitizeText($value): ?string
    {
        $text = trim((string)($value ?? ''));
        return $text === '' ? null : $text;
    }

    private function sanitizeInt($value): ?int
    {
        if ($value === '' || $value === null) {
            return null;
        }

        return (int)$value;
    }
}

