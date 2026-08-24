<?php

// ============================================================
// iRepairShopSystem - One-Time Setup Script
// Visit this URL once to fix permissions, then it self-deletes
// ============================================================

$basePath = dirname(__DIR__);
$results = [];
$errors = [];

// Directories that need to be writable
$directories = [
    $basePath . '/storage',
    $basePath . '/storage/app',
    $basePath . '/storage/app/public',
    $basePath . '/storage/framework',
    $basePath . '/storage/framework/cache',
    $basePath . '/storage/framework/sessions',
    $basePath . '/storage/framework/views',
    $basePath . '/storage/logs',
    $basePath . '/bootstrap/cache',
];

foreach ($directories as $dir) {
    if (!is_dir($dir)) {
        if (mkdir($dir, 0775, true)) {
            $results[] = "✅ Created: $dir";
        } else {
            $errors[] = "❌ Failed to create: $dir";
        }
    }

    if (is_dir($dir)) {
        if (chmod($dir, 0775)) {
            $results[] = "✅ Permissions fixed: $dir";
        } else {
            $errors[] = "❌ Failed to set permissions: $dir";
        }
    }
}

// Self-delete this file after running
$selfDelete = false;
if (empty($errors)) {
    $selfDelete = @unlink(__FILE__);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>iRepairShopSystem Setup</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: sans-serif; background: #0f172a; color: #e2e8f0; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px; }
        .card { background: #1e293b; border-radius: 12px; padding: 32px; max-width: 640px; width: 100%; box-shadow: 0 4px 24px rgba(0,0,0,0.4); }
        h1 { font-size: 22px; margin-bottom: 4px; color: #f1f5f9; }
        p.sub { color: #94a3b8; font-size: 14px; margin-bottom: 24px; }
        .item { font-size: 14px; padding: 6px 0; border-bottom: 1px solid #334155; }
        .item:last-child { border-bottom: none; }
        .success { color: #4ade80; }
        .error { color: #f87171; }
        .notice { margin-top: 24px; padding: 16px; border-radius: 8px; font-size: 14px; }
        .notice.ok { background: #14532d; color: #86efac; }
        .notice.fail { background: #450a0a; color: #fca5a5; }
        .btn { display: inline-block; margin-top: 20px; padding: 10px 24px; background: #3b82f6; color: white; border-radius: 8px; text-decoration: none; font-size: 14px; }
        .btn:hover { background: #2563eb; }
    </style>
</head>
<body>
<div class="card">
    <h1>⚙️ iRepairShopSystem Setup</h1>
    <p class="sub">One-time permission fixer</p>

    <div>
        <?php foreach ($results as $result): ?>
            <div class="item success"><?= htmlspecialchars($result) ?></div>
        <?php endforeach; ?>
        <?php foreach ($errors as $error): ?>
            <div class="item error"><?= htmlspecialchars($error) ?></div>
        <?php endforeach; ?>
    </div>

    <?php if (empty($errors)): ?>
        <div class="notice ok">
            ✅ All permissions fixed successfully!
            <?php if ($selfDelete): ?>
                This setup file has been <strong>deleted automatically</strong> for security.
            <?php endif; ?>
        </div>
        <a href="/" class="btn">Go to App →</a>
    <?php else: ?>
        <div class="notice fail">
            ❌ Some permissions could not be set. You may need admin/SSH access.
        </div>
    <?php endif; ?>
</div>
</body>
</html>
