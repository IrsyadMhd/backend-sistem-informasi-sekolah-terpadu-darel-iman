<?php

namespace App\Contracts;

use App\Models\Student;

interface SipdeiProviderInterface
{
    public function isConfigured(): bool;

    public function getBillingHistory(string $nisPembayaran, array $filters = [], bool $forceRefresh = false): array;

    public function formatBillsForPortal(array $sipdeiTagihanList, Student $student): array;

    public function createVaPayment(string $nisPembayaran, string $bank, array $items): array;
}

