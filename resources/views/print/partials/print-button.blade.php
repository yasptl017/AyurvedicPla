<div class="page-print-actions">
    <button type="button" class="page-print-actions__back" onclick="goBackFromPrintPage()">&larr; Back</button>
    <button type="button" onclick="window.print()">Print</button>
</div>

<script>
    function goBackFromPrintPage() {
        if (window.history.length > 1) {
            window.history.back();

            return;
        }

        window.close();

        setTimeout(() => {
            if (! window.closed && document.referrer) {
                window.location.href = document.referrer;
            }
        }, 200);
    }
</script>

<style>
    .page-print-actions {
        display: flex;
        justify-content: center;
        gap: 12px;
        margin: 32px 0 24px;
    }

    .page-print-actions button {
        padding: 10px 32px;
        font-size: 16px;
        font-weight: 600;
        color: #fff;
        background: #2563eb;
        border: none;
        border-radius: 6px;
        cursor: pointer;
    }

    .page-print-actions button:hover {
        background: #1d4ed8;
    }

    .page-print-actions .page-print-actions__back {
        color: #374151;
        background: #e5e7eb;
    }

    .page-print-actions .page-print-actions__back:hover {
        background: #d1d5db;
    }

    @media print {
        .page-print-actions {
            display: none !important;
        }
    }
</style>
