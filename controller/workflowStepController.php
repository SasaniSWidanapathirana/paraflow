<?php
declare(strict_types=1);

/** Workflow steps are fixed (see views/admin/workflows.php), so changes are always refused. */
require_once __DIR__ . '/../includes/functions.php';

json_out(['success' => false, 'message' => 'Workflow steps are fixed and cannot be changed.'], 403);
