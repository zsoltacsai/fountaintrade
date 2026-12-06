<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

final class PreviewFindings
{
    public bool $missingVatIdentity = false;

    public bool $missingVatMapping = false;

    public bool $inconsistentAmounts = false;

    public bool $missingSaleSerial = false;

    public bool $missingModifyingSerial = false;

    public bool $unusableSerialRange = false;
}
