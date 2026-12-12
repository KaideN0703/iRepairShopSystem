<style>
    /* Thermal rolls (58mm and 80mm). Wider paper keeps the normal layout. */
    @media print and (max-width: 90mm) {
        * { color: #000 !important; }
        body { max-width: none; margin: 0; padding: 0 1mm; font-size: 11px; line-height: 1.35; overflow-wrap: anywhere; }
        h1 { font-size: 15px; }
        h2 { font-size: 12px; }
        h1, h2, p, table { margin: 0 0 6px; }
        .receipt-head, .signatures { display: block !important; }
        .receipt-head > div { margin-bottom: 6px; }
        .signatures p { margin-top: 28px; }
        table, tbody, tfoot, tr, th, td { display: block; width: auto; }
        thead { display: none !important; }
        tr { border-top: 1px dashed #000; padding: 3px 0; }
        th, td { border: 0; padding: 0; }
        tfoot tr { display: flex; justify-content: space-between; }
        ul { padding-left: 12px; }
    }
</style>
