<?php
declare(strict_types=1);

function render_roles(array $user): void
{
    if (($user['role'] ?? '') !== 'super_admin') {
        echo '<div class="card muted">Role Management &amp; RBAC is restricted to Head Office Super Administrators.</div>';
        return;
    }

    $pdo = db();
    $sub = preg_replace('/[^a-z_]/', '', (string) ($_GET['sub'] ?? 'matrix'));
    if (!in_array($sub, ['matrix', 'roles', 'users'], true)) {
        $sub = 'matrix';
    }

    $roles = all_roles(false);
    $catalog = rbac_permission_catalog();
    $totalPermCount = count(all_permission_keys());

    // Count users per role
    $userCounts = [];
    foreach ($pdo->query('SELECT role, COUNT(*) AS cnt FROM users GROUP BY role')->fetchAll() as $uc) {
        $userCounts[(string) $uc['role']] = (int) $uc['cnt'];
    }

    $selectedSlug = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string) ($_GET['role'] ?? 'teacher')));
    $selectedRole = get_role($selectedSlug);
    if (!$selectedRole) {
        $selectedSlug = 'teacher';
        $selectedRole = get_role('teacher') ?? ($roles[0] ?? null);
        if ($selectedRole) {
            $selectedSlug = (string) $selectedRole['slug'];
        }
    }
    ?>
    <div class="page-head">
      <div>
        <h1>Role Management &amp; RBAC</h1>
        <p class="muted">Control exact software access for every role using simple checkboxes — minimum-privilege defaults included</p>
      </div>
      <div class="head-actions">
        <a href="index.php?tab=settings&sub=staff" class="btn btn-outline">Staff Accounts</a>
        <a href="index.php?tab=roles&sub=roles#create-role" class="btn btn-primary">+ Create Custom Role</a>
      </div>
    </div>

    <div class="subtabs">
      <a href="index.php?tab=roles&sub=matrix&role=<?= e($selectedSlug) ?>" class="<?= $sub === 'matrix' ? 'active' : '' ?>">Permission Checkboxes</a>
      <a href="index.php?tab=roles&sub=roles" class="<?= $sub === 'roles' ? 'active' : '' ?>">Manage Roles (<?= e(count($roles)) ?>)</a>
      <a href="index.php?tab=roles&sub=users" class="<?= $sub === 'users' ? 'active' : '' ?>">Assign User Roles</a>
    </div>

    <?php if ($sub === 'matrix' && $selectedRole):
      $isSuperAdmin = ($selectedSlug === 'super_admin');
      $isStudentRole = ($selectedSlug === 'student');
      $rolePerms = get_role_permissions($selectedSlug);
      $enabledCnt = count(array_filter($rolePerms));
      $isSystem = (int) ($selectedRole['is_system'] ?? 0) === 1;
      $assignedCnt = (int) ($userCounts[$selectedSlug] ?? 0);
    ?>
      <div class="card">
        <div class="xs muted" style="font-weight:700;text-transform:uppercase;letter-spacing:.05em;margin-bottom:8px">Select Role to Configure</div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <?php foreach ($roles as $r):
            $rs = (string) $r['slug'];
            $rp = get_role_permissions($rs);
            $ec = count(array_filter($rp));
            $active = ($rs === $selectedSlug);
          ?>
            <a href="index.php?tab=roles&sub=matrix&role=<?= e($rs) ?>"
               class="btn btn-xs <?= $active ? 'btn-primary' : 'btn-outline' ?>"
               style="padding:7px 12px">
              <span><?= e($r['name']) ?></span>
              <span class="xs" style="opacity:.78">(<?= e($ec) ?>/<?= e($totalPermCount) ?>)</span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="card">
        <div class="row-between" style="flex-wrap:wrap;gap:12px;margin-bottom:14px">
          <div>
            <h2 style="margin:0 0 4px">
              <?= e($selectedRole['name']) ?>
              <span class="tag <?= $isSystem ? 'tag-navy' : 'tag-gold' ?>" style="margin-left:6px"><?= $isSystem ? 'System Default' : 'Custom Role' ?></span>
              <span class="tag <?= ($selectedRole['login_channel'] ?? 'cms') === 'admin' ? 'tag-red' : 'tag-green' ?>" style="margin-left:4px">
                <?= ($selectedRole['login_channel'] ?? 'cms') === 'admin' ? 'Admin Lock Login' : 'CMS Login' ?>
              </span>
            </h2>
            <p class="sm muted" style="margin:0">
              <?= e($selectedRole['description'] ?: 'Custom role configured via checkboxes.') ?>
              &nbsp;·&nbsp; <strong><?= e($assignedCnt) ?></strong> user(s) assigned
              &nbsp;·&nbsp; <strong><?= e($enabledCnt) ?> / <?= e($totalPermCount) ?></strong> features enabled
            </p>
          </div>
          <?php if (!$isSuperAdmin && !$isStudentRole): ?>
            <div class="actions-cell">
              <button type="button" class="btn btn-xs btn-outline" onclick="rbacToggleAll(true)">Tick All</button>
              <button type="button" class="btn btn-xs btn-outline" onclick="rbacReadOnly()">Read Only</button>
              <button type="button" class="btn btn-xs btn-outline" onclick="rbacToggleAll(false)">Clear All</button>
              <?php if ($isSystem): ?>
                <form method="post" class="inline" onsubmit="return confirm(<?= e(json_encode('Reset ' . $selectedRole['name'] . ' back to minimum default permissions?')) ?>);">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reset_role_defaults">
                  <input type="hidden" name="role_slug" value="<?= e($selectedSlug) ?>">
                  <button type="submit" class="btn btn-xs btn-danger">Reset Default</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>

        <?php if ($isSuperAdmin): ?>
          <div class="flash flash-info" style="margin-bottom:14px">
            <strong>Super Administrator</strong> always keeps full unrestricted access to every module, Role Management, Settings, and Branch Controls so you can never lock yourself out. It can only sign in via the footer lock icon.
          </div>
        <?php elseif ($isStudentRole): ?>
          <div class="flash flash-warning" style="margin-bottom:14px">
            <strong>Student</strong> accounts are isolated to the Student Self-Service Portal (`My Portal` &amp; `My Profile`) and cannot access staff/admin sidebar modules.
          </div>
        <?php endif; ?>

        <form method="post" id="rbacMatrixForm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_role_permissions">
          <input type="hidden" name="role_slug" value="<?= e($selectedSlug) ?>">

          <div class="grid-2" style="gap:14px">
            <?php
            $grpIdx = 0;
            foreach ($catalog as $groupName => $items):
              $grpIdx++;
              $grpId = 'rbac-grp-' . $grpIdx;
            ?>
              <div class="list-item" id="<?= e($grpId) ?>" style="padding:14px">
                <div class="row-between" style="margin-bottom:10px;padding-bottom:6px;border-bottom:1px solid var(--border)">
                  <strong style="font-size:13.5px"><?= e($groupName) ?></strong>
                  <?php if (!$isSuperAdmin && !$isStudentRole): ?>
                    <button type="button" class="btn btn-xs btn-outline" onclick="rbacToggleGroup('<?= e($grpId) ?>')">Toggle Group</button>
                  <?php endif; ?>
                </div>
                <div style="display:flex;flex-direction:column;gap:7px">
                  <?php foreach ($items as $pk => $plbl):
                    $checked = $isSuperAdmin ? true : (!empty($rolePerms[$pk]));
                    $isRead = str_ends_with($pk, 'Read') || $pk === 'viewRevenue' || $pk === 'branchesView';
                    $isDanger = ($pk === 'studentsDelete' || $pk === 'feesWrite' || $pk === 'hrWrite');
                  ?>
                    <label class="radio-opt sm" style="align-items:flex-start;gap:8px;padding:3px 2px">
                      <input type="checkbox"
                             class="rbac-chk"
                             data-read="<?= $isRead ? '1' : '0' ?>"
                             name="perms[<?= e($pk) ?>]"
                             value="1"
                             <?= $checked ? 'checked' : '' ?>
                             <?= ($isSuperAdmin || $isStudentRole) ? 'disabled' : '' ?>>
                      <span style="flex:1">
                        <?= e($plbl) ?>
                        <?php if ($isDanger): ?>
                          <span class="tag tag-red" style="font-size:10px;padding:1px 5px;margin-left:4px">Sensitive</span>
                        <?php elseif (!$isRead): ?>
                          <span class="tag tag-gold" style="font-size:10px;padding:1px 5px;margin-left:4px">Write</span>
                        <?php endif; ?>
                      </span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <?php if (!$isSuperAdmin && !$isStudentRole): ?>
            <div class="row-between" style="flex-wrap:wrap;gap:12px;margin-top:16px;padding-top:14px;border-top:1px solid var(--border)">
              <label class="radio-opt sm">
                <input type="checkbox" name="sync_users" value="1" checked>
                <span><strong>Apply immediately to all <?= e($assignedCnt) ?> user(s)</strong> with this role (clears any old custom per-user overrides)</span>
              </label>
              <button type="submit" class="btn btn-primary" style="padding:10px 20px">Save <?= e($selectedRole['name']) ?> Checkboxes</button>
            </div>
          <?php endif; ?>
        </form>
      </div>

      <script>
        function rbacToggleAll(state) {
          document.querySelectorAll('#rbacMatrixForm .rbac-chk:not(:disabled)').forEach(function (el) {
            el.checked = !!state;
          });
        }
        function rbacReadOnly() {
          document.querySelectorAll('#rbacMatrixForm .rbac-chk:not(:disabled)').forEach(function (el) {
            el.checked = el.getAttribute('data-read') === '1';
          });
        }
        function rbacToggleGroup(groupId) {
          var boxes = document.querySelectorAll('#' + groupId + ' .rbac-chk:not(:disabled)');
          var allChecked = true;
          boxes.forEach(function (el) { if (!el.checked) allChecked = false; });
          boxes.forEach(function (el) { el.checked = !allChecked; });
        }
      </script>

    <?php elseif ($sub === 'roles'):
      $editSlug = strtolower(trim((string) ($_GET['edit'] ?? '')));
      $editingRole = $editSlug !== '' ? get_role($editSlug) : null;
    ?>
      <div class="card" id="create-role">
        <h2><?= $editingRole ? 'Edit Role: ' . e($editingRole['name']) : 'Create Custom Role' ?></h2>
        <?php if ($editingRole): ?>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_role_meta">
            <input type="hidden" name="role_slug" value="<?= e($editingRole['slug']) ?>">
            <label>Role Key
              <input type="text" value="<?= e($editingRole['slug']) ?>" disabled>
            </label>
            <label class="span-2">Display Name *
              <input type="text" name="name" required maxlength="80" value="<?= e($editingRole['name']) ?>">
            </label>
            <label class="span-full">Description
              <input type="text" name="description" maxlength="255" value="<?= e($editingRole['description'] ?? '') ?>">
            </label>
            <div class="span-full row-end">
              <a href="index.php?tab=roles&sub=roles" class="btn btn-outline">Cancel</a>
              <button type="submit" class="btn btn-primary">Update Role</button>
            </div>
          </form>
        <?php else: ?>
          <form method="post" class="form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_role">
            <label>Role Name *
              <input type="text" name="name" required maxlength="80" placeholder="e.g. Exam Coordinator">
            </label>
            <label>Role Key / Slug (optional)
              <input type="text" name="slug" maxlength="40" placeholder="e.g. exam_coordinator">
            </label>
            <label>Starting Checkboxes
              <select name="clone_from">
                <option value="">Empty (Minimum Privilege — all unchecked)</option>
                <?php foreach ($roles as $r):
                  if ($r['slug'] === 'super_admin' || $r['slug'] === 'student') continue;
                ?>
                  <option value="<?= e($r['slug']) ?>">Copy from <?= e($r['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="span-full">Description
              <input type="text" name="description" maxlength="255" placeholder="Briefly describe what this role is responsible for">
            </label>
            <div class="span-full row-end">
              <button type="submit" class="btn btn-primary">+ Create Custom Role</button>
            </div>
          </form>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2>All Software Roles</h2>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Role</th>
                <th>Key</th>
                <th>Login Gateway</th>
                <th class="num">Enabled Features</th>
                <th class="num">Users</th>
                <th>Type</th>
                <th class="num">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($roles as $r):
                $rs = (string) $r['slug'];
                $rp = get_role_permissions($rs);
                $ec = count(array_filter($rp));
                $isSys = (int) ($r['is_system'] ?? 0) === 1;
                $uc = (int) ($userCounts[$rs] ?? 0);
              ?>
                <tr>
                  <td>
                    <div style="font-weight:700"><?= e($r['name']) ?></div>
                    <div class="xs muted"><?= e($r['description'] ?: '—') ?></div>
                  </td>
                  <td class="mono sm"><?= e($rs) ?></td>
                  <td>
                    <span class="tag <?= ($r['login_channel'] ?? 'cms') === 'admin' ? 'tag-red' : 'tag-green' ?>">
                      <?= ($r['login_channel'] ?? 'cms') === 'admin' ? 'Admin Lock' : 'CMS Login' ?>
                    </span>
                  </td>
                  <td class="num"><strong><?= e($ec) ?></strong> <span class="xs muted">/ <?= e($totalPermCount) ?></span></td>
                  <td class="num"><?= e($uc) ?></td>
                  <td><span class="tag <?= $isSys ? 'tag-navy' : 'tag-gold' ?>"><?= $isSys ? 'System' : 'Custom' ?></span></td>
                  <td class="num">
                    <div class="actions-cell">
                      <a href="index.php?tab=roles&sub=matrix&role=<?= e($rs) ?>" class="btn btn-xs btn-primary">Checkboxes</a>
                      <a href="index.php?tab=roles&sub=roles&edit=<?= e($rs) ?>#create-role" class="btn btn-xs btn-outline">Edit</a>
                      <?php if (!$isSys): ?>
                        <form method="post" class="inline" onsubmit="return confirm(<?= e(json_encode('Delete custom role ' . $r['name'] . '? Only empty custom roles can be deleted.')) ?>);">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_role">
                          <input type="hidden" name="role_slug" value="<?= e($rs) ?>">
                          <button type="submit" class="btn btn-xs btn-danger">Delete</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php else:
      $staffUsers = $pdo->query("SELECT id, username, name, role, category, active, branch_id, permissions_json FROM users WHERE role != 'student' ORDER BY role ASC, name ASC")->fetchAll();
      $assignableRoles = all_roles(true);
    ?>
      <div class="card">
        <h2>Assign Roles to Staff Accounts</h2>
        <p class="sm muted" style="margin-top:0">Accounts marked <strong>Role Matrix</strong> automatically update whenever you tick or untick checkboxes in the Permission Checkboxes tab.</p>
        <div class="table-wrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Account</th>
                <th>Branch</th>
                <th>Status</th>
                <th>Permission Source</th>
                <th>Assign Role &amp; Save</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($staffUsers as $su):
                $hasOverride = ($su['role'] !== 'super_admin' && !empty($su['permissions_json']));
              ?>
                <tr>
                  <td>
                    <div style="font-weight:700"><?= e($su['name']) ?></div>
                    <div class="xs muted mono">@<?= e($su['username']) ?></div>
                  </td>
                  <td class="sm"><?= e(branch_name((int) ($su['branch_id'] ?? 1))) ?></td>
                  <td><span class="tag <?= (int) $su['active'] === 1 ? 'tag-green' : 'tag-red' ?>"><?= (int) $su['active'] === 1 ? 'Active' : 'Disabled' ?></span></td>
                  <td>
                    <?php if ($su['role'] === 'super_admin'): ?>
                      <span class="tag tag-gold">Full Locked Access</span>
                    <?php elseif ($hasOverride): ?>
                      <span class="tag tag-red">Custom Override</span>
                      <form method="post" class="inline" style="margin-left:4px">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reset_user_perm_override">
                        <input type="hidden" name="user_id" value="<?= e($su['id']) ?>">
                        <button type="submit" class="btn btn-xs btn-outline">Reset</button>
                      </form>
                    <?php else: ?>
                      <span class="tag tag-green">Role Matrix</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <form method="post" class="inline-adjust">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="change_user_role">
                      <input type="hidden" name="user_id" value="<?= e($su['id']) ?>">
                      <select name="role" style="max-width:200px">
                        <?php foreach ($assignableRoles as $ar): ?>
                          <option value="<?= e($ar['slug']) ?>" <?= $su['role'] === $ar['slug'] ? 'selected' : '' ?>>
                            <?= e($ar['name']) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <label class="radio-opt xs" title="Clear any old custom override so the new role's checkboxes apply">
                        <input type="checkbox" name="reset_override" value="1" checked><span>Sync</span>
                      </label>
                      <button type="submit" class="btn btn-xs btn-primary">Save</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif;
}
