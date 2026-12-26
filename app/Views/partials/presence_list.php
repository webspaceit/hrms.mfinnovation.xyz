<?php
// ============================================================
// Active Users list rows (dashboard widget + heartbeat refresh).
// Expects $presenceRows from Presence::snapshot().
// ============================================================
$presenceRows = $presenceRows ?? [];
?>
<?php if (empty($presenceRows)): ?>
    <div class="p-4 text-muted"><?php echo t('presence_empty', 'No user activity recorded yet.'); ?></div>
<?php else: ?>
    <?php foreach ($presenceRows as $row): ?>
        <?php
        $status = in_array($row['status'], ['online', 'away', 'offline'], true) ? $row['status'] : 'offline';
        ?>
        <div class="presence-row presence-row-<?php echo e($status); ?>">
            <span class="presence-avatar presence-avatar-<?php echo e($row['type']); ?>" aria-hidden="true"><?php echo e($row['initials']); ?></span>
            <div class="presence-meta">
                <div class="presence-name-line">
                    <span class="presence-name"><?php echo e($row['name']); ?></span>
                    <?php if (!empty($row['is_self'])): ?>
                        <span class="badge bg-primary-subtle text-primary-emphasis"><?php echo t('presence_you', 'You'); ?></span>
                    <?php endif; ?>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis"><?php echo e($row['role']); ?></span>
                </div>
                <?php if ($row['page'] !== '' || $row['client'] !== '' || !empty($row['unit'])): ?>
                <div class="presence-sub">
                    <?php if (!empty($row['unit'])): ?>
                        <span><i class="bi bi-door-open"></i> <?php echo e($row['unit']); ?></span>
                    <?php endif; ?>
                    <?php if ($row['page'] !== ''): ?>
                        <span><i class="bi bi-window"></i> <?php echo e($row['page']); ?></span>
                    <?php endif; ?>
                    <?php if ($row['client'] !== ''): ?>
                        <span><i class="bi bi-<?php echo ($row['client_key'] ?? '') === 'app' ? 'android2' : 'globe'; ?>"></i> <?php echo e($row['client']); ?></span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="presence-right">
                <span class="presence-state presence-state-<?php echo e($status); ?>">
                    <span class="presence-dot presence-dot-<?php echo e($status); ?>"></span><?php echo e($row['status_label']); ?>
                </span>
                <span class="presence-ago"><?php echo e($row['last_seen']); ?></span>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
