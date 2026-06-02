<style>
    body {
        font-family: dejavusans, sans-serif;
        font-size: 10px;
        color: #1e293b;
        margin: 0;
        padding: 0;
    }

    /* Company header block — table layout only (TCPDF-safe) */
    table.erp-header-table {
        width: 100%;
        border: 1px solid #cbd5e1;
        border-collapse: collapse;
        margin-bottom: 12px;
        background-color: #f8fafc;
    }
    table.erp-header-table td {
        border: none;
        padding: 10px 12px;
        vertical-align: middle;
    }
    .erp-logo-cell {
        width: 95px;
    }
    .erp-logo-cell img {
        width: 78px;
        height: 58px;
    }
    .erp-company-name {
        font-size: 15px;
        font-weight: bold;
        color: #0f172a;
        margin-bottom: 4px;
    }
    .erp-company-line {
        font-size: 10px;
        color: #475569;
        line-height: 1.45;
        margin: 0;
    }

    /* Report title */
    .erp-report-title {
        font-size: 16px;
        font-weight: bold;
        color: #0b1f44;
        text-align: center;
        margin: 0 0 4px 0;
        padding: 0 0 8px 0;
        border-bottom: 2px solid #0b1f44;
    }
    .erp-report-subtitle {
        font-size: 10px;
        color: #64748b;
        text-align: center;
        margin: 0 0 12px 0;
    }

    /* Data tables — do not style generic table tag */
    table.erp-data-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 8px;
        margin-bottom: 10px;
    }
    table.erp-data-table th {
        background-color: #0b1f44;
        color: #ffffff;
        font-size: 9.5px;
        font-weight: bold;
        padding: 7px 6px;
        border: 1px solid #0b1f44;
        text-align: left;
    }
    table.erp-data-table td {
        font-size: 9.5px;
        padding: 6px 6px;
        border: 1px solid #cbd5e1;
        vertical-align: top;
        word-wrap: break-word;
    }
    table.erp-data-table tr.erp-row-alt td {
        background-color: #f1f5f9;
    }

    table.erp-params-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
    }
    table.erp-params-table th {
        background-color: #e2e8f0;
        font-size: 9px;
        padding: 5px 6px;
        border: 1px solid #cbd5e1;
        width: 32%;
    }
    table.erp-params-table td {
        font-size: 9px;
        padding: 5px 6px;
        border: 1px solid #cbd5e1;
    }

    .erp-footer {
        font-size: 8.5px;
        color: #64748b;
        text-align: right;
        margin-top: 12px;
    }
    .erp-empty {
        text-align: center;
        padding: 14px;
        color: #64748b;
        font-size: 10px;
        border: 1px dashed #94a3b8;
        margin-top: 8px;
    }
    .text-right { text-align: right; }
    .total-row td { font-weight: bold; background-color: #e2e8f0; }
</style>
