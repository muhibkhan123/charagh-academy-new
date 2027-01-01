import React, { useState } from 'react';
import {
  Database,
  Download,
  Edit,
  KeyRound,
  Plus,
  RefreshCw,
  Shield,
  Trash2,
  Upload,
} from 'lucide-react';
import {
  AcademySettings,
  ConfirmOptions,
  CourseItem,
  LogType,
  PermissionKey,
  Permissions,
  UserAccount,
} from '../types';
import {
  BackupPayload,
  DEFAULT_LOGO,
  DEFAULT_TEACHER_PERMISSIONS,
  VALID_LICENSE_KEY,
  formatCurrency,
} from '../utils/helpers';
import { AcademyLogo, Modal } from './UI';

const PERMISSION_GROUPS: { title: string; items: { key: PermissionKey; label: string }[] }[] = [
  {
    title: 'Dashboard & Finances',
    items: [
      { key: 'viewRevenue', label: 'View revenue, arrears, and income/expenses ledger' },
      { key: 'reportsRead', label: 'Access reports and CSV exports' },
    ],
  },
  {
    title: 'Students, Admissions & Attendance',
    items: [
      { key: 'studentsRead', label: 'View student directory' },
      { key: 'studentsWrite', label: 'Enroll new students and edit records' },
      { key: 'studentsDelete', label: 'Permanently delete student records' },
      { key: 'inquiriesRead', label: 'View admissions inquiries CRM' },
      { key: 'inquiriesWrite', label: 'Add, update, and convert inquiry leads' },
      { key: 'attendanceRead', label: 'View attendance register and summaries' },
      { key: 'attendanceWrite', label: 'Mark and update daily attendance' },
    ],
  },
  {
    title: 'Timetable, Assignments & Notices',
    items: [
      { key: 'timetableRead', label: 'View weekly class timetable' },
      { key: 'timetableWrite', label: 'Create and edit timetable slots' },
      { key: 'assignmentsRead', label: 'View assignments and study materials' },
      { key: 'assignmentsWrite', label: 'Post assignments, grade work, and add materials' },
      { key: 'noticesRead', label: 'View notice board circulars' },
      { key: 'noticesWrite', label: 'Publish, pin, and delete notices' },
    ],
  },
  {
    title: 'Fee Collection & HR Payroll',
    items: [
      { key: 'feesRead', label: 'View fee accounts, installments, and pending balances' },
      { key: 'feesWrite', label: 'Record payments, schedule installments, and issue receipts' },
      { key: 'hrRead', label: 'View staff directory and monthly payroll' },
      { key: 'hrWrite', label: 'Manage staff profiles, generate payroll, and mark paid' },
    ],
  },
  {
    title: 'Assessments',
    items: [
      { key: 'assessmentsRead', label: 'View tests, MCQ bank, and results' },
      { key: 'assessmentsWrite', label: 'Create/edit tests, MCQs, and speech marks' },
    ],
  },
];

export const SettingsTab: React.FC<{
  settings: AcademySettings;
  setSettings: React.Dispatch<React.SetStateAction<AcademySettings>>;
  courses: CourseItem[];
  onAddCourse: (course: Omit<CourseItem, 'id'>) => void;
  onUpdateCourse: (oldName: string, updated: CourseItem) => void;
  onDeleteCourse: (course: CourseItem) => void;
  users: UserAccount[];
  setUsers: React.Dispatch<React.SetStateAction<UserAccount[]>>;
  currentUser: UserAccount;
  dbConnected: boolean;
  lastDbSync: string | null;
  onConnectDb: () => void;
  onSyncDbNow: () => void;
  onLoadDbFile: () => void;
  onExportBackup: () => void;
  onRestoreBackup: (payload: BackupPayload) => void;
  onResetDemoData: () => void;
  onDeactivateLicense: () => void;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  settings,
  setSettings,
  courses,
  onAddCourse,
  onUpdateCourse,
  onDeleteCourse,
  users,
  setUsers,
  currentUser,
  dbConnected,
  lastDbSync,
  onConnectDb,
  onSyncDbNow,
  onLoadDbFile,
  onExportBackup,
  onRestoreBackup,
  onResetDemoData,
  onDeactivateLicense,
  logActivity,
  notify,
  confirmAction,
}) => {
  const [section, setSection] = useState<'profile' | 'courses' | 'staff' | 'data'>('profile');

  // Course modal state
  const [courseModal, setCourseModal] = useState<{
    mode: 'new' | 'edit';
    oldName: string;
    data: CourseItem;
  } | null>(null);

  // Staff modal state
  const [staffForm, setStaffForm] = useState<{
    id: number | null;
    name: string;
    email: string;
    phone: string;
    username: string;
    password: string;
    role: 'super_admin' | 'teacher';
    category: string;
    active: boolean;
  }>({
    id: null,
    name: '',
    email: '',
    phone: '',
    username: '',
    password: '',
    role: 'teacher',
    category: courses[0]?.name || 'Computer Science',
    active: true,
  });
  const [showStaffModal, setShowStaffModal] = useState(false);
  const [permUser, setPermUser] = useState<UserAccount | null>(null);

  const handleLogoUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      notify('Logo image must be under 2 MB.', 'warning');
      return;
    }
    const reader = new FileReader();
    reader.onload = () => {
      if (typeof reader.result === 'string') {
        setSettings((prev) => ({ ...prev, logo: reader.result as string }));
        notify('Academy logo updated.', 'success');
      }
    };
    reader.readAsDataURL(file);
    e.target.value = '';
  };

  const handleSaveStaff = (e: React.FormEvent) => {
    e.preventDefault();
    const uname = staffForm.username.trim().toLowerCase();

    if (staffForm.id !== null) {
      const conflict = users.some((u) => u.id !== staffForm.id && u.username.toLowerCase() === uname);
      if (conflict) {
        notify('That username is already taken.', 'error');
        return;
      }
      setUsers((prev) =>
        prev.map((u) =>
          u.id === staffForm.id
            ? {
                ...u,
                name: staffForm.name.trim(),
                email: staffForm.email.trim(),
                phone: staffForm.phone.trim(),
                username: uname,
                password: staffForm.password.trim() || u.password,
                role: staffForm.role,
                category: staffForm.role === 'teacher' ? staffForm.category : undefined,
                active: staffForm.active,
              }
            : u
        )
      );
      logActivity(`Updated staff account: ${uname}`, 'info');
      notify('Staff account updated.', 'success');
    } else {
      if (users.some((u) => u.username.toLowerCase() === uname)) {
        notify('That username is already taken.', 'error');
        return;
      }
      const newAccount: UserAccount = {
        id: Date.now(),
        name: staffForm.name.trim(),
        email: staffForm.email.trim(),
        phone: staffForm.phone.trim(),
        username: uname,
        password: staffForm.password.trim() || '123',
        role: staffForm.role,
        category: staffForm.role === 'teacher' ? staffForm.category : undefined,
        active: true,
        permissions: staffForm.role === 'super_admin' ? undefined : { ...DEFAULT_TEACHER_PERMISSIONS },
      };
      setUsers((prev) => [...prev, newAccount]);
      logActivity(`Created staff account: ${uname} (${staffForm.role})`, 'warning');
      notify(`Created account @${uname}.`, 'success');
    }
    setShowStaffModal(false);
  };

  const handleDeleteStaff = (u: UserAccount) => {
    if (u.id === currentUser.id) {
      notify('You cannot delete your own active account.', 'warning');
      return;
    }
    confirmAction({
      title: 'Delete staff account?',
      message: `Revoke access and delete @${u.username} (${u.name})?`,
      confirmLabel: 'Delete Account',
      danger: true,
      onConfirm: () => {
        setUsers((prev) => prev.filter((item) => item.id !== u.id));
        logActivity(`Deleted staff account @${u.username}`, 'error');
        notify(`Deleted @${u.username}.`, 'info');
      },
    });
  };

  const togglePerm = (key: PermissionKey) => {
    if (!permUser) return;
    const current: Partial<Permissions> = permUser.permissions || { ...DEFAULT_TEACHER_PERMISSIONS };
    setPermUser({
      ...permUser,
      permissions: { ...current, [key]: !current[key] },
    });
  };

  const savePerms = () => {
    if (!permUser) return;
    setUsers((prev) => prev.map((u) => (u.id === permUser.id ? permUser : u)));
    logActivity(`Updated permissions for @${permUser.username}`, 'warning');
    notify(`Permissions saved for ${permUser.name}.`, 'success');
    setPermUser(null);
  };

  const handleRestoreFile = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
      try {
        const parsed = JSON.parse(String(reader.result)) as BackupPayload;
        confirmAction({
          title: 'Restore backup file?',
          message: 'Restoring will overwrite your current local records with the contents of this backup JSON file.',
          confirmLabel: 'Restore Now',
          danger: true,
          onConfirm: () => onRestoreBackup(parsed),
        });
      } catch {
        notify('Invalid JSON backup file.', 'error');
      }
    };
    reader.readAsText(file);
    e.target.value = '';
  };

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-2xl font-bold text-slate-900 tracking-tight">System Settings</h2>
        <p className="text-sm text-slate-500 mt-0.5">
          Configure academy branding, courses, staff access permissions, backups, and licensing.
        </p>
      </div>

      <div className="flex items-center gap-1 overflow-x-auto p-1 bg-slate-100 rounded-lg w-fit max-w-full">
        {[
          { id: 'profile', label: 'Academy Profile' },
          { id: 'courses', label: `Courses (${courses.length})` },
          { id: 'staff', label: 'Staff & Access' },
          { id: 'data', label: 'Backup & License' },
        ].map((t) => (
          <button
            key={t.id}
            type="button"
            onClick={() => setSection(t.id as typeof section)}
            className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap shrink-0 ${
              section === t.id ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            {t.label}
          </button>
        ))}
      </div>

      {/* --- PROFILE --- */}
      {section === 'profile' && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            logActivity('Updated academy profile settings.', 'info');
            notify('Academy profile saved.', 'success');
          }}
          className="bg-white border border-slate-200 rounded-xl p-6 max-w-2xl space-y-5 text-sm"
        >
          <div className="flex items-center gap-4 pb-5 border-b border-slate-100">
            <AcademyLogo src={settings.logo} alt={settings.name} className="h-16 w-16 border border-slate-200" />
            <div className="space-y-1.5">
              <p className="text-xs font-semibold text-slate-800">Academy Logo</p>
              <div className="flex items-center gap-2">
                <label className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 cursor-pointer">
                  Upload New
                  <input type="file" accept="image/png,image/jpeg,image/webp" className="hidden" onChange={handleLogoUpload} />
                </label>
                {settings.logo !== DEFAULT_LOGO && (
                  <button
                    type="button"
                    onClick={() => setSettings((p) => ({ ...p, logo: DEFAULT_LOGO }))}
                    className="text-xs text-slate-500 hover:text-slate-800"
                  >
                    Use Default
                  </button>
                )}
              </div>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Institution Name</label>
              <input
                type="text"
                required
                value={settings.name}
                onChange={(e) => setSettings({ ...settings, name: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Tagline</label>
              <input
                type="text"
                value={settings.tagline}
                onChange={(e) => setSettings({ ...settings, tagline: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Email</label>
              <input
                type="email"
                value={settings.email}
                onChange={(e) => setSettings({ ...settings, email: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Official Phone</label>
              <input
                type="text"
                value={settings.mobile}
                onChange={(e) => setSettings({ ...settings, mobile: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
              />
            </div>
            <div className="sm:col-span-2">
              <label className="block text-xs font-semibold text-slate-700 mb-1">Address</label>
              <input
                type="text"
                value={settings.address}
                onChange={(e) => setSettings({ ...settings, address: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg outline-none focus:border-navy-900"
              />
            </div>
            <div className="sm:col-span-2">
              <label className="block text-xs font-semibold text-slate-700 mb-1">Password Recovery Key (for Forgot Password)</label>
              <input
                type="text"
                value={settings.recoveryKey || ''}
                onChange={(e) => setSettings({ ...settings, recoveryKey: e.target.value })}
                placeholder="e.g. CHARAGH-2026"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs outline-none focus:border-navy-900"
              />
            </div>
          </div>

          <button
            type="submit"
            className="px-5 py-2 bg-navy-900 hover:bg-navy-800 text-white text-xs font-semibold rounded-lg"
          >
            Save Academy Profile
          </button>
        </form>
      )}

      {/* --- COURSES --- */}
      {section === 'courses' && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <p className="text-xs text-slate-500">Renaming a course automatically updates linked students, teachers, MCQs, and tests.</p>
            <button
              type="button"
              onClick={() =>
                setCourseModal({
                  mode: 'new',
                  oldName: '',
                  data: {
                    id: `course-${Date.now()}`,
                    name: '',
                    defaultFee: 15000,
                    duration: '3 Months',
                    schedule: 'Mon–Fri · 9:00 AM',
                    instructor: '',
                    description: '',
                  },
                })
              }
              className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap"
            >
              <Plus size={14} /> Add Course
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            {courses.map((c) => (
              <div key={c.id} className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col justify-between gap-3">
                <div>
                  <div className="flex items-start justify-between gap-2">
                    <h3 className="text-base font-bold text-slate-900">{c.name}</h3>
                    <span className="font-mono text-xs font-bold text-navy-900 shrink-0">{formatCurrency(c.defaultFee)}</span>
                  </div>
                  <p className="text-xs text-slate-500 mt-1">
                    {c.duration} · {c.schedule}{c.instructor ? ` · ${c.instructor}` : ''}
                  </p>
                  {c.description && <p className="text-xs text-slate-600 mt-2">{c.description}</p>}
                </div>
                <div className="flex items-center justify-end gap-1 pt-2 border-t border-slate-100">
                  <button
                    type="button"
                    onClick={() => setCourseModal({ mode: 'edit', oldName: c.name, data: { ...c } })}
                    className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100 rounded-md"
                  >
                    <Edit size={13} /> Edit
                  </button>
                  <button
                    type="button"
                    onClick={() =>
                      confirmAction({
                        title: 'Delete course?',
                        message: `Remove "${c.name}" from the course catalog? Existing enrolled students keep their record text.`,
                        confirmLabel: 'Delete',
                        danger: true,
                        onConfirm: () => onDeleteCourse(c),
                      })
                    }
                    className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50 rounded-md"
                  >
                    <Trash2 size={13} /> Delete
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* --- STAFF --- */}
      {section === 'staff' && (
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <p className="text-xs text-slate-500">Manage administrators and faculty accounts with granular module permissions.</p>
            <button
              type="button"
              onClick={() => {
                setStaffForm({
                  id: null,
                  name: '',
                  email: '',
                  phone: '',
                  username: '',
                  password: '',
                  role: 'teacher',
                  category: courses[0]?.name || 'Computer Science',
                  active: true,
                });
                setShowStaffModal(true);
              }}
              className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap"
            >
              <Plus size={14} /> Add Staff Account
            </button>
          </div>

          <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Name</th>
                    <th className="py-3 px-4 font-semibold">Username</th>
                    <th className="py-3 px-4 font-semibold">Role / Course</th>
                    <th className="py-3 px-4 font-semibold">Status</th>
                    <th className="py-3 px-5 font-semibold text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {users
                    .filter((u) => u.role !== 'student')
                    .map((u) => (
                      <tr key={u.id} className="hover:bg-slate-50/70">
                        <td className="py-3 px-5">
                          <div className="font-semibold text-slate-900">{u.name}</div>
                          <div className="text-xs text-slate-500">{u.email || u.phone || '—'}</div>
                        </td>
                        <td className="py-3 px-4 font-mono text-xs text-slate-700">@{u.username}</td>
                        <td className="py-3 px-4 text-xs text-slate-600">
                          {u.role === 'super_admin' ? 'Super Admin' : `Faculty · ${u.category || 'All'}`}
                        </td>
                        <td className="py-3 px-4 text-xs">
                          <span className={`font-semibold ${u.active === false ? 'text-rose-700' : 'text-emerald-700'}`}>
                            {u.active === false ? 'Disabled' : 'Active'}
                          </span>
                        </td>
                        <td className="py-3 px-5 text-right">
                          <div className="inline-flex items-center gap-1">
                            {u.role !== 'super_admin' && (
                              <button
                                type="button"
                                onClick={() =>
                                  setPermUser({
                                    ...u,
                                    permissions: { ...DEFAULT_TEACHER_PERMISSIONS, ...(u.permissions || {}) },
                                  })
                                }
                                title="Edit permissions"
                                className="p-1.5 text-slate-500 hover:text-navy-900 hover:bg-slate-100 rounded-lg"
                              >
                                <Shield size={15} />
                              </button>
                            )}
                            <button
                              type="button"
                              onClick={() => {
                                setStaffForm({
                                  id: u.id,
                                  name: u.name,
                                  email: u.email || '',
                                  phone: u.phone || '',
                                  username: u.username,
                                  password: '',
                                  role: u.role === 'super_admin' ? 'super_admin' : 'teacher',
                                  category: u.category || courses[0]?.name || 'Computer Science',
                                  active: u.active !== false,
                                });
                                setShowStaffModal(true);
                              }}
                              title="Edit account"
                              className="p-1.5 text-slate-500 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                            >
                              <Edit size={15} />
                            </button>
                            {u.id !== currentUser.id && (
                              <button
                                type="button"
                                onClick={() => handleDeleteStaff(u)}
                                title="Delete account"
                                className="p-1.5 text-slate-500 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                              >
                                <Trash2 size={15} />
                              </button>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* --- DATA, BACKUP & LICENSE --- */}
      {section === 'data' && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <div className="bg-white border border-slate-200 rounded-xl p-6 space-y-4">
            <div className="flex items-start gap-3">
              <Database size={20} className="text-navy-900 shrink-0 mt-0.5" />
              <div>
                <h3 className="text-base font-bold text-slate-900">Local File Sync (TCAdb.json)</h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Connect a JSON database file on your computer for automatic 60-second background saves (Chrome/Edge desktop).
                </p>
              </div>
            </div>
            <p className="text-xs text-slate-600">
              Status:{' '}
              <strong className={dbConnected ? 'text-emerald-700' : 'text-slate-800'}>
                {dbConnected ? 'Connected' : 'Browser local storage only'}
              </strong>
              {lastDbSync ? ` · Last synced ${lastDbSync}` : ''}
            </p>
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                onClick={onConnectDb}
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 hover:bg-navy-800 rounded-lg"
              >
                {dbConnected ? 'Reconnect File' : 'Connect Save File'}
              </button>
              {dbConnected && (
                <button
                  type="button"
                  onClick={onSyncDbNow}
                  className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg"
                >
                  <RefreshCw size={13} /> Sync Now
                </button>
              )}
              <button
                type="button"
                onClick={onLoadDbFile}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg"
              >
                Open DB File
              </button>
            </div>
          </div>

          <div className="bg-white border border-slate-200 rounded-xl p-6 space-y-4">
            <h3 className="text-base font-bold text-slate-900">Backup & Restore</h3>
            <p className="text-xs text-slate-500">
              Export a full JSON snapshot of students, receipts, attendance, courses, tests, MCQs, and ledger entries. Compatible with legacy portal backups.
            </p>
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                onClick={onExportBackup}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 hover:bg-navy-800 rounded-lg"
              >
                <Download size={14} /> Download Backup
              </button>
              <input type="file" accept=".json" id="restore-json" className="hidden" onChange={handleRestoreFile} />
              <label
                htmlFor="restore-json"
                className="cursor-pointer inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg"
              >
                <Upload size={14} /> Restore JSON
              </label>
            </div>
          </div>

          <div className="bg-white border border-slate-200 rounded-xl p-6 space-y-3">
            <div className="flex items-center gap-2">
              <KeyRound size={18} className="text-gold-600" />
              <h3 className="text-base font-bold text-slate-900">Node License</h3>
            </div>
            <div className="text-xs space-y-1.5 text-slate-600 tabular-nums">
              <p>Status: <strong className="text-emerald-700">Active (Lifetime)</strong></p>
              <p>License Key: <span className="font-mono text-slate-900">{VALID_LICENSE_KEY}</span></p>
            </div>
            <button
              type="button"
              onClick={() =>
                confirmAction({
                  title: 'Deactivate device license?',
                  message: 'This locks the portal until a valid license key is entered again.',
                  confirmLabel: 'Deactivate',
                  danger: true,
                  onConfirm: onDeactivateLicense,
                })
              }
              className="px-4 py-2 text-xs font-semibold text-rose-700 bg-rose-50 border border-rose-200 hover:bg-rose-100 rounded-lg"
            >
              Deactivate License
            </button>
          </div>

          <div className="bg-white border border-rose-200 rounded-xl p-6 space-y-3">
            <h3 className="text-base font-bold text-rose-800">Reset Portal Data</h3>
            <p className="text-xs text-slate-600">
              Restore the initial sample academy records. Export a backup first if you want to keep your changes.
            </p>
            <button
              type="button"
              onClick={() =>
                confirmAction({
                  title: 'Reset all data to defaults?',
                  message: 'All students, receipts, attendance, tests, and transactions created locally will be replaced with default sample records.',
                  confirmLabel: 'Reset Data',
                  danger: true,
                  onConfirm: onResetDemoData,
                })
              }
              className="px-4 py-2 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg"
            >
              Reset to Sample Data
            </button>
          </div>

          <div className="lg:col-span-2 bg-navy-950 text-white rounded-xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border border-navy-800">
            <div className="space-y-1.5 max-w-2xl">
              <div className="flex items-center gap-2">
                <Database size={18} className="text-gold-400 shrink-0" />
                <h3 className="text-base font-bold text-white">Standalone PHP 8+ Edition (XAMPP / cPanel / MySQL)</h3>
              </div>
              <p className="text-xs text-slate-300 leading-relaxed">
                Download the complete PHP 8+ portal with every academy module, printable sheets, Student Portal, and built-in security. Runs immediately with zero-setup SQLite (<span className="font-mono text-gold-300">php -S localhost:8000</span> or XAMPP <span className="font-mono text-gold-300">htdocs</span>), or switch to MySQL/MariaDB using the included <span className="font-mono text-gold-300">schema.mysql.sql</span> and <span className="font-mono text-gold-300">.env.example</span>.
              </p>
            </div>
            <a
              href="/the-charagh-academy-php.zip"
              download="the-charagh-academy-php.zip"
              className="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-xs font-bold text-navy-950 bg-gold-400 hover:bg-gold-300 rounded-lg shrink-0 transition-colors"
            >
              <Download size={14} /> Download PHP Edition (.zip)
            </a>
          </div>
        </div>
      )}

      {/* Course Edit/Add Modal */}
      {courseModal && (
        <Modal
          title={courseModal.mode === 'new' ? 'Add Course' : 'Edit Course'}
          onClose={() => setCourseModal(null)}
          size="md"
          footer={
            <>
              <button type="button" onClick={() => setCourseModal(null)} className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg">
                Cancel
              </button>
              <button type="submit" form="course-form" className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg">
                Save Course
              </button>
            </>
          }
        >
          <form
            id="course-form"
            onSubmit={(e) => {
              e.preventDefault();
              const trimmedName = courseModal.data.name.trim();
              if (!trimmedName) return;
              if (courseModal.mode === 'new') {
                if (courses.some((c) => c.name.toLowerCase() === trimmedName.toLowerCase())) {
                  notify('A course with that name already exists.', 'warning');
                  return;
                }
                onAddCourse({
                  name: trimmedName,
                  defaultFee: Number(courseModal.data.defaultFee) || 0,
                  duration: courseModal.data.duration,
                  schedule: courseModal.data.schedule,
                  instructor: courseModal.data.instructor,
                  description: courseModal.data.description,
                });
              } else {
                onUpdateCourse(courseModal.oldName, { ...courseModal.data, name: trimmedName });
              }
              setCourseModal(null);
            }}
            className="space-y-4 text-sm"
          >
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Course Name *</label>
              <input
                type="text"
                required
                value={courseModal.data.name}
                onChange={(e) => setCourseModal({ ...courseModal, data: { ...courseModal.data, name: e.target.value } })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
              />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Default Fee (Rs.)</label>
                <input
                  type="number"
                  min="0"
                  value={courseModal.data.defaultFee}
                  onChange={(e) => setCourseModal({ ...courseModal, data: { ...courseModal.data, defaultFee: Number(e.target.value) } })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Duration</label>
                <input
                  type="text"
                  value={courseModal.data.duration}
                  onChange={(e) => setCourseModal({ ...courseModal, data: { ...courseModal.data, duration: e.target.value } })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
                />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Schedule / Timing</label>
                <input
                  type="text"
                  value={courseModal.data.schedule}
                  onChange={(e) => setCourseModal({ ...courseModal, data: { ...courseModal.data, schedule: e.target.value } })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Lead Instructor</label>
                <input
                  type="text"
                  value={courseModal.data.instructor || ''}
                  onChange={(e) => setCourseModal({ ...courseModal, data: { ...courseModal.data, instructor: e.target.value } })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
                />
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Description</label>
              <textarea
                rows={2}
                value={courseModal.data.description || ''}
                onChange={(e) => setCourseModal({ ...courseModal, data: { ...courseModal.data, description: e.target.value } })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm resize-none"
              />
            </div>
          </form>
        </Modal>
      )}

      {/* Staff Add/Edit Modal */}
      {showStaffModal && (
        <Modal
          title={staffForm.id ? 'Edit Staff Account' : 'Create Staff Account'}
          onClose={() => setShowStaffModal(false)}
          size="md"
          footer={
            <>
              <button type="button" onClick={() => setShowStaffModal(false)} className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg">
                Cancel
              </button>
              <button type="submit" form="staff-form" className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg">
                Save Account
              </button>
            </>
          }
        >
          <form id="staff-form" onSubmit={handleSaveStaff} className="space-y-4 text-sm">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Full Name *</label>
                <input type="text" required value={staffForm.name} onChange={(e) => setStaffForm({ ...staffForm, name: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Username *</label>
                <input type="text" required value={staffForm.username} onChange={(e) => setStaffForm({ ...staffForm, username: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Email</label>
                <input type="email" value={staffForm.email} onChange={(e) => setStaffForm({ ...staffForm, email: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Phone</label>
                <input type="text" value={staffForm.phone} onChange={(e) => setStaffForm({ ...staffForm, phone: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                {staffForm.id ? 'New Password (leave blank to keep current)' : 'Initial Password *'}
              </label>
              <input
                type="password"
                required={staffForm.id === null}
                value={staffForm.password}
                onChange={(e) => setStaffForm({ ...staffForm, password: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
              />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Role</label>
                <select
                  value={staffForm.role}
                  onChange={(e) => setStaffForm({ ...staffForm, role: e.target.value as 'super_admin' | 'teacher' })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white"
                >
                  <option value="teacher">Faculty / Staff</option>
                  <option value="super_admin">Super Admin</option>
                </select>
              </div>
              {staffForm.role === 'teacher' && (
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Assigned Course</label>
                  <select
                    value={staffForm.category}
                    onChange={(e) => setStaffForm({ ...staffForm, category: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white"
                  >
                    {courses.map((c) => <option key={c.id} value={c.name}>{c.name}</option>)}
                  </select>
                </div>
              )}
            </div>
            {staffForm.id !== null && staffForm.id !== currentUser.id && (
              <label className="flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer">
                <input
                  type="checkbox"
                  checked={staffForm.active}
                  onChange={(e) => setStaffForm({ ...staffForm, active: e.target.checked })}
                  className="rounded border-slate-300"
                />
                Account is active (uncheck to temporarily disable sign-in)
              </label>
            )}
          </form>
        </Modal>
      )}

      {/* Permissions Modal */}
      {permUser && (
        <Modal
          title="Access Permissions"
          subtitle={`${permUser.name} (@${permUser.username})`}
          onClose={() => setPermUser(null)}
          size="lg"
          footer={
            <>
              <button type="button" onClick={() => setPermUser(null)} className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg">
                Cancel
              </button>
              <button type="button" onClick={savePerms} className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg">
                Save Permissions
              </button>
            </>
          }
        >
          <div className="space-y-4">
            {PERMISSION_GROUPS.map((group) => (
              <div key={group.title} className="border border-slate-200 rounded-xl overflow-hidden">
                <div className="bg-slate-50 px-4 py-2.5 text-xs font-bold text-slate-700 border-b border-slate-200">
                  {group.title}
                </div>
                <div className="p-4 space-y-2.5">
                  {group.items.map((item) => (
                    <label key={item.key} className="flex items-center gap-3 text-sm text-slate-700 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={Boolean(permUser.permissions?.[item.key])}
                        onChange={() => togglePerm(item.key)}
                        className="h-4 w-4 rounded border-slate-300"
                      />
                      <span>{item.label}</span>
                    </label>
                  ))}
                </div>
              </div>
            ))}
          </div>
        </Modal>
      )}
    </div>
  );
};
