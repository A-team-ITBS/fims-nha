<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * BIR Form 1600-PT — Monthly Remittance Return of Other Percentage Taxes Withheld, for ONE month (payload { fiscal_yr, month }):
 * the percentage-tax ATC lines on the Remittance List (CoSW workers' WB080 3 %, vendors' WB… codes). See Bir1600PrintService.
 */
class Bir1600ptPrintService extends Bir1600PrintService
{
    protected const TYPE = 'PT';
}
