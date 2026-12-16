<?php if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(403); exit('Forbidden'); } ?>
/* Sticky Columns CSS for Module Tables */
<style>
    /* First column: Checkbox - sticky */
    thead tr th:nth-child(1),
    tbody tr td:nth-child(1) {
        position: sticky !important;
        left: 0;
        z-index: 20;
        background-color: #EFF4FF;
    }

    html.dark thead tr th:nth-child(1),
    html.dark tbody tr td:nth-child(1) {
        background-color: #151C26;
    }

    /* Second column: Primary identifier - sticky */
    thead tr th:nth-child(2),
    tbody tr td:nth-child(2) {
        position: sticky !important;
        left: 36px;
        z-index: 19;
        background-color: #EFF4FF;
    }

    html.dark thead tr th:nth-child(2),
    html.dark tbody tr td:nth-child(2) {
        background-color: #151C26;
    }

    thead tr th:nth-child(1),
    thead tr th:nth-child(2) {
        background-color: #E7EEFD;
    }

    html.dark thead tr th:nth-child(1),
    html.dark thead tr th:nth-child(2) {
        background-color: #19202A;
    }

    thead tr th:nth-child(1)::after,
    tbody tr td:nth-child(1)::after,
    thead tr th:nth-child(2)::after,
    tbody tr td:nth-child(2)::after {
        content: '';
        position: absolute;
        top: 0;
        right: -8px;
        bottom: 0;
        width: 8px;
        background: linear-gradient(to right, rgba(0, 0, 0, 0.06), transparent);
        pointer-events: none;
    }

    html.dark thead tr th:nth-child(1)::after,
    html.dark tbody tr td:nth-child(1)::after,
    html.dark thead tr th:nth-child(2)::after,
    html.dark tbody tr td:nth-child(2)::after {
        background: linear-gradient(to right, rgba(0, 0, 0, 0.22), transparent);
    }
</style>
