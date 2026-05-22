<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../models/ReportModel.php';

const REPORT_ROWS_PER_PAGE = 6;

function report_page_context(mysqli $conn, array $user): array {
    $filters = report_normalize_filters($_GET);
    $currentPage = max(1, (int)($_GET['page'] ?? 1));
    $perPage = REPORT_ROWS_PER_PAGE;

    // Branch admins can only see reports for their branch
    $isSuperAdmin = has_role(['super_admin']);
    $userBranchId = (int)($user['branch_id'] ?? 0);
    if (!$isSuperAdmin && $userBranchId > 0) {
        $filters['branchId'] = $userBranchId;
    }

    $result     = report_fetch_rows($conn, $filters['reportType'], $filters['dateFrom'], $filters['dateTo'], $filters['branchId'], $currentPage, $perPage);
    $reportData = $result['rows'];
    $totalRows  = $result['total'];
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $currentPage = min($currentPage, $totalPages);

    return [
        'reportType'    => $filters['reportType'],
        'preset'        => $filters['preset'],
        'dateFrom'      => $filters['dateFrom'],
        'dateTo'        => $filters['dateTo'],
        'branchId'      => $filters['branchId'],
        'branchOptions' => report_get_branches($conn, $isSuperAdmin ? 0 : $userBranchId),
        'isSuperAdmin'  => $isSuperAdmin,
        'userBranchName'=> ($user['branch_name'] ?? null),
        'needsBranch'   => (!$isSuperAdmin && $userBranchId === 0),
        'reportData'    => $reportData,
        'reportTitle'   => report_title_for($filters['reportType']),
        'currentPage'   => $currentPage,
        'totalPages'    => $totalPages,
        'totalRows'     => $totalRows,
        'hasNextPage'   => $currentPage < $totalPages,
        'hasPrevPage'   => $currentPage > 1,
    ];
}