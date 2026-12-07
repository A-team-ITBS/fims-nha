<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * BIR Form 1600-VT — Monthly Remittance Return of Value-Added Tax Withheld, for ONE month (payload { fiscal_yr, month }):
 * the withholding-VAT ATC lines on the Remittance List (WV010 / WV020) and the VAT deduction lines. See Bir1600PrintService.
 * Template: _shared/template/bir_1600vt.pdf (the old ACCOUNTING "1600-VT January 2018 ENCS final.pdf" — same field names as 1600-PT).
 */
class Bir1600vtPrintService extends Bir1600PrintService
{
    protected const TYPE = 'VT';
}
