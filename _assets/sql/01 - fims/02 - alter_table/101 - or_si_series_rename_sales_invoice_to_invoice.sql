-- OR/SI registry: the Sales Invoice type is simply "Invoice".
UPDATE fims.or_si_series SET invoice_type = 'Invoice' WHERE invoice_type = 'Sales Invoice';
