import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  Activity,
  Bell,
  BookOpen,
  Briefcase,
  Calendar,
  CalendarCheck,
  ClipboardList,
  Database,
  DollarSign,
  FileText,
  GraduationCap,
  LogOut,
  Menu,
  Search,
  Settings,
  ShieldCheck,
  UserPlus,
  Users,
  Wallet,
  X,
} from 'lucide-react';
import {
  AcademyNotice,
  AcademySettings,
  AssessmentTest,
  AssignmentItem,
  AssignmentSubmission,
  AttendanceRecord,
  AuditLog,
  ConfirmOptions,
  CourseItem,
  FeeInstallment,
  FeePayment,
  InquiryLead,
  LedgerTransaction,
  LogType,
  McqItem,
  PayrollRecord,
  RecurringExpense,
  StaffProfile,
  Student,
  StudyMaterial,
  TabId,
  TestResult,
  TimetableSlot,
  ToastMessage,
  UserAccount,
} from './types';
import {
  DEFAULT_ASSIGNMENTS,
  DEFAULT_ATTENDANCE,
  DEFAULT_COURSES,
  DEFAULT_FEE_PAYMENTS,
  DEFAULT_INQUIRIES,
  DEFAULT_INSTALLMENTS,
  DEFAULT_LOGS,
  DEFAULT_MCQS,
  DEFAULT_NOTICES,
  DEFAULT_PAYROLL_RECORDS,
  DEFAULT_RECURRING_EXPENSES,
  DEFAULT_SETTINGS,
  DEFAULT_STAFF_PROFILES,
  DEFAULT_STUDENTS,
  DEFAULT_STUDY_MATERIALS,
  DEFAULT_SUBMISSIONS,
  DEFAULT_TESTS,
  DEFAULT_TEST_RESULTS,
  DEFAULT_TIMETABLE,
  DEFAULT_TRANSACTIONS,
  DEFAULT_USERS,
} from './data/defaults';
import {
  BackupPayload,
  DEFAULT_LOGO,
  VALID_LICENSE_KEY,
  downloadJSON,
  hasPerm,
  loadStorage,
  normalizeCourses,
  todayISO,
} from './utils/helpers';
import {
  AcademyLogo,
  ConfirmDialog,
  OfflineIndicator,
  PWAInstallButton,
  ToastContainer,
} from './components/UI';
import { LicenseScreen, LoginScreen } from './components/AuthViews';
import { DashboardTab } from './components/DashboardTab';
import { StudentsTab } from './components/StudentsTab';
import { InquiriesTab } from './components/InquiriesTab';
import { AttendanceTab } from './components/AttendanceTab';
import { TimetableTab } from './components/TimetableTab';
import { FeesTab } from './components/FeesTab';
import { FinancesTab } from './components/FinancesTab';
import { HRPayrollTab } from './components/HRPayrollTab';
import { AssessmentsTab } from './components/AssessmentsTab';
import { AssignmentsTab } from './components/AssignmentsTab';
import { NoticesTab } from './components/NoticesTab';
import { StudentPortalTab } from './components/StudentPortalTab';
import { ReportsTab } from './components/ReportsTab';
import { SettingsTab } from './components/SettingsTab';
import { LogsTab } from './components/LogsTab';
import { ProfileTab } from './components/ProfileTab';
import { CommandPalette } from './components/CommandPalette';

type FileHandleLike = {
  createWritable: () => Promise<{
    write: (data: string) => Promise<void>;
    close: () => Promise<void>;
  }>;
};

type WindowWithFS = Window & {
  showSaveFilePicker?: (opts: {
    suggestedName: string;
    types: { description: string; accept: Record<string, string[]> }[];
  }) => Promise<FileHandleLike>;
  showOpenFilePicker?: (opts: {
    types: { description: string; accept: Record<string, string[]> }[];
  }) => Promise<{ getFile: () => Promise<File> }[]>;
};

const loadInitialSettings = (): AcademySettings => {
  const saved = loadStorage<Partial<AcademySettings>>('tca_settings', DEFAULT_SETTINGS);
  const logo =
    saved.logo && !saved.logo.includes('via.placeholder.com') && !saved.logo.includes('placehold.co')
      ? saved.logo
      : DEFAULT_LOGO;
  return { ...DEFAULT_SETTINGS, ...saved, logo };
};

const loadInitialCourses = (): CourseItem[] => {
  const storedCourses = loadStorage<unknown>('tca_courses', null);
  if (Array.isArray(storedCourses) && storedCourses.length > 0) {
    return normalizeCourses(storedCourses);
  }
  const legacySubjects = loadStorage<unknown>('tca_subjects', null);
  if (Array.isArray(legacySubjects) && legacySubjects.length > 0) {
    return normalizeCourses(legacySubjects);
  }
  return DEFAULT_COURSES;
};

export default function App() {
  // Persisted states
  const [academySettings, setAcademySettings] = useState<AcademySettings>(loadInitialSettings);
  const [courses, setCourses] = useState<CourseItem[]>(loadInitialCourses);
  const [users, setUsers] = useState<UserAccount[]>(() => loadStorage('tca_users', DEFAULT_USERS));
  const [students, setStudents] = useState<Student[]>(() => loadStorage('tca_students', DEFAULT_STUDENTS));
  const [feePayments, setFeePayments] = useState<FeePayment[]>(() => loadStorage('tca_feePayments', DEFAULT_FEE_PAYMENTS));
  const [attendance, setAttendance] = useState<AttendanceRecord[]>(() => loadStorage('tca_attendance', DEFAULT_ATTENDANCE));
  const [mcqBank, setMcqBank] = useState<McqItem[]>(() => loadStorage('tca_mcqBank', DEFAULT_MCQS));
  const [tests, setTests] = useState<AssessmentTest[]>(() => loadStorage('tca_tests', DEFAULT_TESTS));
  const [testResults, setTestResults] = useState<TestResult[]>(() => loadStorage('tca_testResults', DEFAULT_TEST_RESULTS));
  const [transactions, setTransactions] = useState<LedgerTransaction[]>(() => loadStorage('tca_transactions', DEFAULT_TRANSACTIONS));
  const [inquiries, setInquiries] = useState<InquiryLead[]>(() => loadStorage('tca_inquiries', DEFAULT_INQUIRIES));
  const [timetable, setTimetable] = useState<TimetableSlot[]>(() => loadStorage('tca_timetable', DEFAULT_TIMETABLE));
  const [assignments, setAssignments] = useState<AssignmentItem[]>(() => loadStorage('tca_assignments', DEFAULT_ASSIGNMENTS));
  const [submissions, setSubmissions] = useState<AssignmentSubmission[]>(() => loadStorage('tca_submissions', DEFAULT_SUBMISSIONS));
  const [studyMaterials, setStudyMaterials] = useState<StudyMaterial[]>(() => loadStorage('tca_studyMaterials', DEFAULT_STUDY_MATERIALS));
  const [staffProfiles, setStaffProfiles] = useState<StaffProfile[]>(() => loadStorage('tca_staffProfiles', DEFAULT_STAFF_PROFILES));
  const [payrollRecords, setPayrollRecords] = useState<PayrollRecord[]>(() => loadStorage('tca_payrollRecords', DEFAULT_PAYROLL_RECORDS));
  const [installments, setInstallments] = useState<FeeInstallment[]>(() => loadStorage('tca_installments', DEFAULT_INSTALLMENTS));
  const [recurringExpenses, setRecurringExpenses] = useState<RecurringExpense[]>(() => loadStorage('tca_recurringExpenses', DEFAULT_RECURRING_EXPENSES));
  const [notices, setNotices] = useState<AcademyNotice[]>(() => loadStorage('tca_notices', DEFAULT_NOTICES));
  const [logs, setLogs] = useState<AuditLog[]>(() => loadStorage('tca_logs', DEFAULT_LOGS));

  const [currentUser, setCurrentUser] = useState<UserAccount | null>(() => loadStorage('tca_currentUser', null));
  const [activeTab, setActiveTab] = useState<TabId>(() => loadStorage<TabId>('tca_activeTab', 'dashboard'));

  // Default to licensed so preview opens straight to Login; admin can deactivate from Settings to test activation lock
  const [isLicensed, setIsLicensed] = useState<boolean>(() => {
    return localStorage.getItem('tca_license_active') !== 'revoked';
  });

  // UI states
  const [mobileNavOpen, setMobileNavOpen] = useState(false);
  const [commandOpen, setCommandOpen] = useState(false);
  const [toasts, setToasts] = useState<ToastMessage[]>([]);
  const [confirmOptions, setConfirmOptions] = useState<ConfirmOptions | null>(null);

  // Physical JSON DB file sync
  const dbHandleRef = useRef<FileHandleLike | null>(null);
  const [dbConnected, setDbConnected] = useState(false);
  const [lastDbSync, setLastDbSync] = useState<string | null>(null);

  const notify = useCallback((text: string, type: ToastMessage['type'] = 'info') => {
    const id = Date.now() + Math.floor(Math.random() * 1000);
    setToasts((prev) => [...prev.slice(-3), { id, text, type }]);
    window.setTimeout(() => {
      setToasts((prev) => prev.filter((t) => t.id !== id));
    }, 3800);
  }, []);

  const dismissToast = useCallback((id: number) => {
    setToasts((prev) => prev.filter((t) => t.id !== id));
  }, []);

  const logActivity = useCallback(
    (action: string, type: LogType = 'info', overrideUser?: string) => {
      const entry: AuditLog = {
        id: Date.now() + Math.floor(Math.random() * 100),
        action,
        user: overrideUser || currentUser?.username || 'System',
        time: new Date().toLocaleString(),
        type,
      };
      setLogs((prev) => [entry, ...prev].slice(0, 500));
    },
    [currentUser]
  );

  // Auto-save to localStorage
  useEffect(() => {
    localStorage.setItem('tca_settings', JSON.stringify(academySettings));
    localStorage.setItem('tca_courses', JSON.stringify(courses));
    localStorage.setItem('tca_subjects', JSON.stringify(courses.map((c) => c.name)));
    localStorage.setItem('tca_users', JSON.stringify(users));
    localStorage.setItem('tca_students', JSON.stringify(students));
    localStorage.setItem('tca_feePayments', JSON.stringify(feePayments));
    localStorage.setItem('tca_attendance', JSON.stringify(attendance));
    localStorage.setItem('tca_mcqBank', JSON.stringify(mcqBank));
    localStorage.setItem('tca_tests', JSON.stringify(tests));
    localStorage.setItem('tca_testResults', JSON.stringify(testResults));
    localStorage.setItem('tca_transactions', JSON.stringify(transactions));
    localStorage.setItem('tca_inquiries', JSON.stringify(inquiries));
    localStorage.setItem('tca_timetable', JSON.stringify(timetable));
    localStorage.setItem('tca_assignments', JSON.stringify(assignments));
    localStorage.setItem('tca_submissions', JSON.stringify(submissions));
    localStorage.setItem('tca_studyMaterials', JSON.stringify(studyMaterials));
    localStorage.setItem('tca_staffProfiles', JSON.stringify(staffProfiles));
    localStorage.setItem('tca_payrollRecords', JSON.stringify(payrollRecords));
    localStorage.setItem('tca_installments', JSON.stringify(installments));
    localStorage.setItem('tca_recurringExpenses', JSON.stringify(recurringExpenses));
    localStorage.setItem('tca_notices', JSON.stringify(notices));
    localStorage.setItem('tca_logs', JSON.stringify(logs));
  }, [
    academySettings,
    courses,
    users,
    students,
    feePayments,
    attendance,
    mcqBank,
    tests,
    testResults,
    transactions,
    inquiries,
    timetable,
    assignments,
    submissions,
    studyMaterials,
    staffProfiles,
    payrollRecords,
    installments,
    recurringExpenses,
    notices,
    logs,
  ]);

  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setCommandOpen((prev) => !prev);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);

  useEffect(() => {
    localStorage.setItem('tca_currentUser', JSON.stringify(currentUser));
    localStorage.setItem('tca_activeTab', JSON.stringify(activeTab));
  }, [currentUser, activeTab]);

  // Build snapshot payload
  const buildBackupPayload = useCallback(
    (): BackupPayload => ({
      settings: academySettings,
      courses,
      subjects: courses.map((c) => c.name),
      users,
      students,
      feePayments,
      attendance,
      mcqBank,
      tests,
      testResults,
      transactions,
      inquiries,
      timetable,
      assignments,
      submissions,
      studyMaterials,
      staffProfiles,
      payrollRecords,
      installments,
      recurringExpenses,
      notices,
      logs,
      backupDate: new Date().toISOString(),
    }),
    [
      academySettings,
      courses,
      users,
      students,
      feePayments,
      attendance,
      mcqBank,
      tests,
      testResults,
      transactions,
      inquiries,
      timetable,
      assignments,
      submissions,
      studyMaterials,
      staffProfiles,
      payrollRecords,
      installments,
      recurringExpenses,
      notices,
      logs,
    ]
  );

  const writeDbHandle = useCallback(
    async (silent = false) => {
      const handle = dbHandleRef.current;
      if (!handle) return;
      try {
        const writable = await handle.createWritable();
        await writable.write(JSON.stringify(buildBackupPayload(), null, 2));
        await writable.close();
        const stamp = new Date().toLocaleTimeString();
        setLastDbSync(stamp);
        if (!silent) notify(`Synced TCAdb.json at ${stamp}.`, 'success');
      } catch {
        if (!silent) notify('Could not write to database file. Make sure it is not locked by another program.', 'error');
      }
    },
    [buildBackupPayload, notify]
  );

  useEffect(() => {
    if (!dbConnected) return;
    const id = window.setInterval(() => {
      void writeDbHandle(true);
    }, 60000);
    return () => window.clearInterval(id);
  }, [dbConnected, writeDbHandle]);

  const handleConnectDb = async () => {
    const win = window as WindowWithFS;
    if (!win.showSaveFilePicker) {
      notify('Direct file sync requires Chrome or Edge desktop. Use Download Backup instead.', 'warning');
      return;
    }
    try {
      const handle = await win.showSaveFilePicker({
        suggestedName: 'TCAdb.json',
        types: [{ description: 'JSON Database', accept: { 'application/json': ['.json'] } }],
      });
      dbHandleRef.current = handle;
      setDbConnected(true);
      await writeDbHandle(false);
      logActivity('Connected local TCAdb.json file for automatic 1-minute sync.', 'success');
    } catch {
      // User cancelled picker
    }
  };

  const applyBackup = useCallback(
    (payload: BackupPayload) => {
      if (payload.settings) {
        setAcademySettings((prev) => ({
          ...prev,
          ...payload.settings,
          logo: payload.settings?.logo || prev.logo || DEFAULT_LOGO,
        }));
      }
      if (payload.courses) setCourses(normalizeCourses(payload.courses));
      else if (payload.subjects) setCourses(normalizeCourses(payload.subjects));
      if (Array.isArray(payload.users)) setUsers(payload.users);
      if (Array.isArray(payload.students)) setStudents(payload.students);
      if (Array.isArray(payload.feePayments)) setFeePayments(payload.feePayments);
      if (Array.isArray(payload.attendance)) setAttendance(payload.attendance);
      if (Array.isArray(payload.mcqBank)) setMcqBank(payload.mcqBank);
      if (Array.isArray(payload.tests)) setTests(payload.tests);
      if (Array.isArray(payload.testResults)) setTestResults(payload.testResults);
      if (Array.isArray(payload.transactions)) setTransactions(payload.transactions);
      if (Array.isArray(payload.inquiries)) setInquiries(payload.inquiries as InquiryLead[]);
      if (Array.isArray(payload.timetable)) setTimetable(payload.timetable as TimetableSlot[]);
      if (Array.isArray(payload.assignments)) setAssignments(payload.assignments as AssignmentItem[]);
      if (Array.isArray(payload.submissions)) setSubmissions(payload.submissions as AssignmentSubmission[]);
      if (Array.isArray(payload.studyMaterials)) setStudyMaterials(payload.studyMaterials as StudyMaterial[]);
      if (Array.isArray(payload.staffProfiles)) setStaffProfiles(payload.staffProfiles as StaffProfile[]);
      if (Array.isArray(payload.payrollRecords)) setPayrollRecords(payload.payrollRecords as PayrollRecord[]);
      if (Array.isArray(payload.installments)) setInstallments(payload.installments as FeeInstallment[]);
      if (Array.isArray(payload.recurringExpenses)) setRecurringExpenses(payload.recurringExpenses as RecurringExpense[]);
      if (Array.isArray(payload.notices)) setNotices(payload.notices as AcademyNotice[]);
      if (Array.isArray(payload.logs)) setLogs(payload.logs);
      logActivity('Restored portal records from JSON backup file.', 'warning');
      notify('Backup restored successfully.', 'success');
    },
    [logActivity, notify]
  );

  const handleLoadDbFile = async () => {
    const win = window as WindowWithFS;
    if (!win.showOpenFilePicker) {
      notify('Use the Restore JSON button to load a backup file in this browser.', 'warning');
      return;
    }
    try {
      const [fileHandle] = await win.showOpenFilePicker({
        types: [{ description: 'JSON Database', accept: { 'application/json': ['.json'] } }],
      });
      const file = await fileHandle.getFile();
      const text = await file.text();
      applyBackup(JSON.parse(text) as BackupPayload);
    } catch {
      // Cancelled or invalid
    }
  };

  const handleExportBackup = () => {
    downloadJSON(`TCA_System_Backup_${todayISO()}.json`, buildBackupPayload());
    logActivity('Downloaded full JSON system backup.', 'info');
    notify('Backup JSON downloaded.', 'success');
  };

  const handleResetDemoData = () => {
    setAcademySettings(DEFAULT_SETTINGS);
    setCourses(DEFAULT_COURSES);
    setUsers(DEFAULT_USERS);
    setStudents(DEFAULT_STUDENTS);
    setFeePayments(DEFAULT_FEE_PAYMENTS);
    setAttendance(DEFAULT_ATTENDANCE);
    setMcqBank(DEFAULT_MCQS);
    setTests(DEFAULT_TESTS);
    setTestResults(DEFAULT_TEST_RESULTS);
    setTransactions(DEFAULT_TRANSACTIONS);
    setInquiries(DEFAULT_INQUIRIES);
    setTimetable(DEFAULT_TIMETABLE);
    setAssignments(DEFAULT_ASSIGNMENTS);
    setSubmissions(DEFAULT_SUBMISSIONS);
    setStudyMaterials(DEFAULT_STUDY_MATERIALS);
    setStaffProfiles(DEFAULT_STAFF_PROFILES);
    setPayrollRecords(DEFAULT_PAYROLL_RECORDS);
    setInstallments(DEFAULT_INSTALLMENTS);
    setRecurringExpenses(DEFAULT_RECURRING_EXPENSES);
    setNotices(DEFAULT_NOTICES);
    setLogs([
      { id: Date.now(), action: 'Portal reset to default sample records.', user: currentUser?.username || 'System', time: new Date().toLocaleString(), type: 'warning' },
    ]);
    notify('Portal reset to sample data.', 'info');
  };

  const handleConvertLead = (lead: InquiryLead) => {
    const course = courses.find((c) => c.name === lead.course) || courses[0];
    const nextId = students.length > 0 ? Math.max(...students.map((s) => s.id)) + 1 : 1001;
    const newStudent: Student = {
      id: nextId,
      name: lead.name,
      fname: 'Guardian',
      phone: lead.phone,
      gender: 'Male',
      category: lead.course,
      duration: course?.duration || '3 Months',
      batch: 'Morning',
      totalFee: course?.defaultFee || 15000,
      discount: 0,
      paid: 0,
      enrollDate: todayISO(),
      status: 'Active',
      notes: lead.notes ? `Converted from inquiry #${lead.id}: ${lead.notes}` : `Converted from inquiry #${lead.id}`,
    };
    setStudents((prev) => [newStudent, ...prev]);
    setUsers((prev) => [
      ...prev,
      {
        id: Date.now(),
        username: `std_${nextId}`,
        password: '123',
        role: 'student',
        name: lead.name,
        email: lead.email || '',
        phone: lead.phone,
        studentId: nextId,
        active: true,
      },
    ]);
    setInquiries((prev) =>
      prev.map((i) =>
        i.id === lead.id ? { ...i, status: 'Converted', convertedStudentId: nextId } : i
      )
    );
    logActivity(`Converted inquiry #${lead.id} (${lead.name}) to Student #${nextId} (login: std_${nextId})`, 'success');
    notify(`Enrolled ${lead.name} as #${nextId}. Login: std_${nextId} / 123`, 'success');
  };

  // Course CRUD with cascading rename across all linked modules
  const handleAddCourse = (course: Omit<CourseItem, 'id'>) => {
    setCourses((prev) => [...prev, { ...course, id: `course-${Date.now()}` }]);
    logActivity(`Added course: ${course.name}`, 'success');
    notify(`Added course "${course.name}".`, 'success');
  };

  const handleUpdateCourse = (oldName: string, updated: CourseItem) => {
    setCourses((prev) => prev.map((c) => (c.id === updated.id ? updated : c)));
    if (oldName !== updated.name) {
      setStudents((prev) => prev.map((s) => (s.category === oldName ? { ...s, category: updated.name } : s)));
      setUsers((prev) => prev.map((u) => (u.category === oldName ? { ...u, category: updated.name } : u)));
      setMcqBank((prev) => prev.map((m) => (m.subject === oldName ? { ...m, subject: updated.name } : m)));
      setTests((prev) => prev.map((t) => (t.category === oldName ? { ...t, category: updated.name } : t)));
      setAttendance((prev) => prev.map((a) => (a.course === oldName ? { ...a, course: updated.name } : a)));
      setFeePayments((prev) => prev.map((p) => (p.course === oldName ? { ...p, course: updated.name } : p)));
      setInquiries((prev) => prev.map((i) => (i.course === oldName ? { ...i, course: updated.name } : i)));
      setTimetable((prev) => prev.map((t) => (t.course === oldName ? { ...t, course: updated.name } : t)));
      setAssignments((prev) => prev.map((a) => (a.course === oldName ? { ...a, course: updated.name } : a)));
      setStudyMaterials((prev) => prev.map((m) => (m.course === oldName ? { ...m, course: updated.name } : m)));
      setNotices((prev) => prev.map((n) => (n.targetCourse === oldName ? { ...n, targetCourse: updated.name } : n)));
      setStaffProfiles((prev) => prev.map((st) => (st.department === oldName ? { ...st, department: updated.name } : st)));
      logActivity(`Renamed course "${oldName}" to "${updated.name}" across all records.`, 'warning');
      notify(`Course renamed to "${updated.name}".`, 'success');
    } else {
      logActivity(`Updated course settings for "${updated.name}".`, 'info');
      notify(`Course "${updated.name}" updated.`, 'success');
    }
  };

  const handleDeleteCourse = (course: CourseItem) => {
    setCourses((prev) => prev.filter((c) => c.id !== course.id));
    logActivity(`Deleted course: ${course.name}`, 'error');
    notify(`Deleted "${course.name}".`, 'info');
  };

  // Auth handlers
  const handleLoginSuccess = (user: UserAccount) => {
    setCurrentUser(user);
    setActiveTab(user.role === 'student' ? 'student_portal' : 'dashboard');
    logActivity('Signed into portal.', 'success', user.username);
    notify(`Welcome back, ${user.name}.`, 'success');
  };

  const handleLogout = () => {
    logActivity('Signed out of portal.', 'info');
    setCurrentUser(null);
    setActiveTab('dashboard');
    setMobileNavOpen(false);
  };

  const handleResetPassword = (username: string, newPassword: string) => {
    setUsers((prev) =>
      prev.map((u) => (u.username.toLowerCase() === username.toLowerCase() ? { ...u, password: newPassword } : u))
    );
    logActivity(`Password reset via recovery flow for @${username}.`, 'warning', username);
  };

  // Unlicensed lock screen
  if (!isLicensed) {
    return (
      <>
        <LicenseScreen
          settings={academySettings}
          onActivate={(key) => {
            localStorage.setItem('tca_license_active', key || VALID_LICENSE_KEY);
            setIsLicensed(true);
            logActivity('Portal license activated.', 'success', 'License');
            notify('License activated.', 'success');
          }}
        />
        <ToastContainer toasts={toasts} onDismiss={dismissToast} />
      </>
    );
  }

  // Login screen
  if (!currentUser) {
    return (
      <>
        <LoginScreen
          settings={academySettings}
          users={users}
          onLoginSuccess={handleLoginSuccess}
          onResetPassword={handleResetPassword}
        />
        <OfflineIndicator />
        <ToastContainer toasts={toasts} onDismiss={dismissToast} />
      </>
    );
  }

  const navItems: { id: TabId; label: string; icon: React.ComponentType<{ size?: number; className?: string }>; show: boolean; section: 'main' | 'system' }[] =
    currentUser.role === 'student'
      ? [
          { id: 'student_portal', label: 'My Portal', icon: GraduationCap, show: true, section: 'main' },
          { id: 'profile', label: 'Profile & Security', icon: ShieldCheck, show: true, section: 'system' },
        ]
      : [
          { id: 'dashboard', label: 'Dashboard', icon: Activity, show: true, section: 'main' },
          { id: 'inquiries', label: 'Admissions CRM', icon: UserPlus, show: hasPerm(currentUser, 'inquiriesRead'), section: 'main' },
          { id: 'students', label: 'Students', icon: Users, show: hasPerm(currentUser, 'studentsRead'), section: 'main' },
          { id: 'attendance', label: 'Attendance', icon: CalendarCheck, show: hasPerm(currentUser, 'attendanceRead'), section: 'main' },
          { id: 'timetable', label: 'Timetable', icon: Calendar, show: hasPerm(currentUser, 'timetableRead'), section: 'main' },
          { id: 'assignments', label: 'Assignments', icon: BookOpen, show: hasPerm(currentUser, 'assignmentsRead'), section: 'main' },
          { id: 'assessments', label: 'Assessments', icon: ClipboardList, show: hasPerm(currentUser, 'assessmentsRead'), section: 'main' },
          { id: 'fees', label: 'Fee Collection', icon: DollarSign, show: hasPerm(currentUser, 'feesRead'), section: 'main' },
          { id: 'finances', label: 'Income & Expenses', icon: Briefcase, show: hasPerm(currentUser, 'viewRevenue'), section: 'main' },
          { id: 'hr_payroll', label: 'HR & Payroll', icon: Wallet, show: hasPerm(currentUser, 'hrRead'), section: 'main' },
          { id: 'notices', label: 'Notice Board', icon: Bell, show: hasPerm(currentUser, 'noticesRead'), section: 'main' },
          { id: 'reports', label: 'Reports', icon: FileText, show: hasPerm(currentUser, 'reportsRead'), section: 'system' },
          { id: 'profile', label: 'Profile & Security', icon: ShieldCheck, show: true, section: 'system' },
          { id: 'settings', label: 'Settings', icon: Settings, show: currentUser.role === 'super_admin', section: 'system' },
          { id: 'logs', label: 'Audit Trails', icon: FileText, show: currentUser.role === 'super_admin', section: 'system' },
        ];

  const mainNav = navItems.filter((n) => n.show && n.section === 'main');
  const systemNav = navItems.filter((n) => n.show && n.section === 'system');
  const activeLabel = navItems.find((n) => n.id === activeTab)?.label || 'Dashboard';

  const selectTab = (id: TabId) => {
    setActiveTab(id);
    setMobileNavOpen(false);
  };

  const SidebarContent = (
    <div className="h-full flex flex-col bg-navy-950 text-white">
      <div className="px-5 py-6 border-b border-white/10 flex items-center gap-3">
        <AcademyLogo src={academySettings.logo} alt={academySettings.name} className="h-11 w-11 border border-white/20" />
        <div className="min-w-0">
          <h1 className="font-bold text-sm leading-tight truncate">{academySettings.name}</h1>
          <p className="text-[11px] text-blue-200/80 mt-0.5 truncate">
            {currentUser.role === 'super_admin' ? 'Administrator' : currentUser.role === 'student' ? 'Student Portal' : currentUser.category || 'Faculty'}
          </p>
        </div>
        <button
          type="button"
          aria-label="Close navigation"
          onClick={() => setMobileNavOpen(false)}
          className="ml-auto md:hidden p-1.5 text-blue-200 hover:text-white"
        >
          <X size={18} />
        </button>
      </div>

      <nav className="flex-1 overflow-y-auto custom-scrollbar-dark px-3 py-5 space-y-6">
        <div>
          <p className="px-3 mb-2 text-[11px] font-medium text-blue-300/70">Workspace</p>
          <div className="space-y-0.5">
            {mainNav.map((item) => {
              const Icon = item.icon;
              const active = activeTab === item.id;
              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => selectTab(item.id)}
                  className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors whitespace-nowrap ${
                    active
                      ? 'bg-navy-800 text-white'
                      : 'text-blue-100/80 hover:bg-white/5 hover:text-white'
                  }`}
                >
                  <Icon size={17} className={active ? 'text-gold-400 shrink-0' : 'text-blue-300/80 shrink-0'} />
                  <span className="truncate">{item.label}</span>
                </button>
              );
            })}
          </div>
        </div>

        <div>
          <p className="px-3 mb-2 text-[11px] font-medium text-blue-300/70">System</p>
          <div className="space-y-0.5">
            {systemNav.map((item) => {
              const Icon = item.icon;
              const active = activeTab === item.id;
              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => selectTab(item.id)}
                  className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors whitespace-nowrap ${
                    active
                      ? 'bg-navy-800 text-white'
                      : 'text-blue-100/80 hover:bg-white/5 hover:text-white'
                  }`}
                >
                  <Icon size={17} className={active ? 'text-gold-400 shrink-0' : 'text-blue-300/80 shrink-0'} />
                  <span className="truncate">{item.label}</span>
                </button>
              );
            })}
          </div>
        </div>
      </nav>

      <div className="p-4 border-t border-white/10 space-y-3">
        <div className="px-1">
          <p className="text-xs font-semibold text-white truncate">{currentUser.name}</p>
          <p className="text-[11px] text-blue-300/80 font-mono truncate">@{currentUser.username}</p>
        </div>
        <button
          type="button"
          onClick={handleLogout}
          className="w-full flex items-center justify-center gap-2 py-2 px-3 rounded-lg border border-white/15 bg-white/5 hover:bg-rose-600/90 hover:border-rose-500 text-xs font-semibold text-blue-100 hover:text-white transition-colors"
        >
          <LogOut size={14} /> Sign Out
        </button>
      </div>
    </div>
  );

  return (
    <div className="min-h-screen flex bg-slate-50 text-slate-900">
      {/* Desktop Sidebar */}
      <aside className="hidden md:block w-64 shrink-0 no-print sticky top-0 h-screen">
        {SidebarContent}
      </aside>

      {/* Mobile Drawer */}
      {mobileNavOpen && (
        <div className="fixed inset-0 z-50 md:hidden flex no-print">
          <div className="fixed inset-0 bg-slate-900/50" onClick={() => setMobileNavOpen(false)} />
          <aside className="relative w-64 max-w-[82vw] h-full z-10 shadow-2xl">
            {SidebarContent}
          </aside>
        </div>
      )}

      {/* Main Column */}
      <div className="flex-1 min-w-0 flex flex-col">
        <header className="sticky top-0 z-20 h-14 bg-white border-b border-slate-200 px-4 md:px-8 flex items-center justify-between gap-4 no-print">
          <div className="flex items-center gap-3 min-w-0">
            <button
              type="button"
              aria-label="Open navigation menu"
              onClick={() => setMobileNavOpen(true)}
              className="md:hidden p-1.5 rounded-lg text-slate-600 hover:bg-slate-100 shrink-0"
            >
              <Menu size={20} />
            </button>
            <div className="flex items-center gap-2 text-sm min-w-0">
              <span className="hidden sm:inline text-slate-400 truncate">{academySettings.name}</span>
              <span className="hidden sm:inline text-slate-300">/</span>
              <span className="font-semibold text-slate-900 truncate whitespace-nowrap">{activeLabel}</span>
            </div>
          </div>

          <div className="flex items-center gap-2.5 shrink-0">
            <button
              type="button"
              onClick={() => setCommandOpen(true)}
              className="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-colors whitespace-nowrap shrink-0"
              aria-label="Quick search"
            >
              <Search size={13} />
              <span className="hidden sm:inline">Search...</span>
              <kbd className="hidden md:inline font-mono text-[10px] text-slate-400 bg-white px-1 py-0.5 rounded border border-slate-200">
                ⌘K
              </kbd>
            </button>
            {currentUser.role === 'super_admin' && (
              <button
                type="button"
                onClick={dbConnected ? () => void writeDbHandle(false) : handleConnectDb}
                className={`hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors whitespace-nowrap shrink-0 ${
                  dbConnected
                    ? 'bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100'
                    : 'bg-white text-slate-700 border border-slate-300 hover:bg-slate-50'
                }`}
              >
                <Database size={13} />
                {dbConnected ? 'Sync DB' : 'Connect DB'}
              </button>
            )}
            <PWAInstallButton
              compact
              onInstalled={() => {
                logActivity('Installed academy portal as standalone app.', 'success');
                notify('App installed.', 'success');
              }}
            />
          </div>
        </header>

        {/* Print Header */}
        <div className="hidden print-only border-b-2 border-navy-900 pb-4 mb-6 text-center px-4 pt-2">
          <h1 className="text-2xl font-bold text-slate-900">{academySettings.name}</h1>
          <p className="text-xs text-slate-600 mt-0.5">{academySettings.tagline}</p>
          <p className="text-xs text-slate-500 mt-0.5">
            {academySettings.address} · {academySettings.mobile} · {academySettings.email}
          </p>
        </div>

        <main className="flex-1 p-4 sm:p-6 md:p-8 max-w-[1320px] w-full mx-auto">
          {activeTab === 'dashboard' && currentUser.role !== 'student' && (
            <DashboardTab
              students={students}
              courses={courses}
              transactions={transactions}
              attendance={attendance}
              testResults={testResults}
              inquiries={inquiries}
              installments={installments}
              notices={notices}
              staffProfiles={staffProfiles}
              payrollRecords={payrollRecords}
              currentUser={currentUser}
              onNavigate={selectTab}
            />
          )}

          {activeTab === 'inquiries' && currentUser.role !== 'student' && hasPerm(currentUser, 'inquiriesRead') && (
            <InquiriesTab
              inquiries={inquiries}
              setInquiries={setInquiries}
              courses={courses}
              currentUser={currentUser}
              onConvertLead={handleConvertLead}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'students' && currentUser.role !== 'student' && hasPerm(currentUser, 'studentsRead') && (
            <StudentsTab
              students={students}
              setStudents={setStudents}
              users={users}
              setUsers={setUsers}
              courses={courses}
              feePayments={feePayments}
              setFeePayments={setFeePayments}
              setTransactions={setTransactions}
              attendance={attendance}
              currentUser={currentUser}
              settings={academySettings}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'attendance' && currentUser.role !== 'student' && hasPerm(currentUser, 'attendanceRead') && (
            <AttendanceTab
              students={students}
              courses={courses}
              attendance={attendance}
              setAttendance={setAttendance}
              currentUser={currentUser}
              logActivity={logActivity}
              notify={notify}
            />
          )}

          {activeTab === 'timetable' && currentUser.role !== 'student' && hasPerm(currentUser, 'timetableRead') && (
            <TimetableTab
              timetable={timetable}
              setTimetable={setTimetable}
              courses={courses}
              currentUser={currentUser}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'assignments' && currentUser.role !== 'student' && hasPerm(currentUser, 'assignmentsRead') && (
            <AssignmentsTab
              assignments={assignments}
              setAssignments={setAssignments}
              submissions={submissions}
              setSubmissions={setSubmissions}
              studyMaterials={studyMaterials}
              setStudyMaterials={setStudyMaterials}
              courses={courses}
              students={students}
              currentUser={currentUser}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'fees' && currentUser.role !== 'student' && hasPerm(currentUser, 'feesRead') && (
            <FeesTab
              students={students}
              setStudents={setStudents}
              feePayments={feePayments}
              setFeePayments={setFeePayments}
              installments={installments}
              setInstallments={setInstallments}
              setTransactions={setTransactions}
              currentUser={currentUser}
              settings={academySettings}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'finances' && currentUser.role !== 'student' && hasPerm(currentUser, 'viewRevenue') && (
            <FinancesTab
              transactions={transactions}
              setTransactions={setTransactions}
              recurringExpenses={recurringExpenses}
              setRecurringExpenses={setRecurringExpenses}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'hr_payroll' && currentUser.role !== 'student' && hasPerm(currentUser, 'hrRead') && (
            <HRPayrollTab
              staffProfiles={staffProfiles}
              setStaffProfiles={setStaffProfiles}
              payrollRecords={payrollRecords}
              setPayrollRecords={setPayrollRecords}
              transactions={transactions}
              setTransactions={setTransactions}
              courses={courses}
              settings={academySettings}
              currentUser={currentUser}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'notices' && currentUser.role !== 'student' && hasPerm(currentUser, 'noticesRead') && (
            <NoticesTab
              notices={notices}
              setNotices={setNotices}
              courses={courses}
              settings={academySettings}
              currentUser={currentUser}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'assessments' && currentUser.role !== 'student' && hasPerm(currentUser, 'assessmentsRead') && (
            <AssessmentsTab
              tests={tests}
              setTests={setTests}
              testResults={testResults}
              setTestResults={setTestResults}
              students={students}
              courses={courses}
              mcqBank={mcqBank}
              setMcqBank={setMcqBank}
              currentUser={currentUser}
              settings={academySettings}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'reports' && currentUser.role !== 'student' && hasPerm(currentUser, 'reportsRead') && (
            <ReportsTab
              students={students}
              courses={courses}
              attendance={attendance}
              transactions={transactions}
              testResults={testResults}
              currentUser={currentUser}
              logActivity={logActivity}
              notify={notify}
            />
          )}

          {activeTab === 'settings' && currentUser.role === 'super_admin' && (
            <SettingsTab
              settings={academySettings}
              setSettings={setAcademySettings}
              courses={courses}
              onAddCourse={handleAddCourse}
              onUpdateCourse={handleUpdateCourse}
              onDeleteCourse={handleDeleteCourse}
              users={users}
              setUsers={setUsers}
              currentUser={currentUser}
              dbConnected={dbConnected}
              lastDbSync={lastDbSync}
              onConnectDb={handleConnectDb}
              onSyncDbNow={() => void writeDbHandle(false)}
              onLoadDbFile={() => void handleLoadDbFile()}
              onExportBackup={handleExportBackup}
              onRestoreBackup={applyBackup}
              onResetDemoData={handleResetDemoData}
              onDeactivateLicense={() => {
                localStorage.setItem('tca_license_active', 'revoked');
                setIsLicensed(false);
                logActivity('License manually deactivated.', 'warning');
              }}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'logs' && currentUser.role === 'super_admin' && (
            <LogsTab
              logs={logs}
              onClearLogs={() => {
                setLogs([{ id: Date.now(), action: 'Audit logs cleared by administrator.', user: currentUser.username, time: new Date().toLocaleString(), type: 'warning' }]);
                notify('Audit logs cleared.', 'info');
              }}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'student_portal' && currentUser.role === 'student' && (
            <StudentPortalTab
              currentUser={currentUser}
              students={students}
              courses={courses}
              tests={tests}
              testResults={testResults}
              setTestResults={setTestResults}
              feePayments={feePayments}
              installments={installments}
              attendance={attendance}
              timetable={timetable}
              assignments={assignments}
              submissions={submissions}
              setSubmissions={setSubmissions}
              studyMaterials={studyMaterials}
              notices={notices}
              settings={academySettings}
              logActivity={logActivity}
              notify={notify}
              confirmAction={setConfirmOptions}
            />
          )}

          {activeTab === 'profile' && (
            <ProfileTab
              currentUser={currentUser}
              users={users}
              setUsers={setUsers}
              setCurrentUser={setCurrentUser}
              logActivity={logActivity}
              notify={notify}
            />
          )}
        </main>
      </div>

      <CommandPalette
        open={commandOpen}
        onClose={() => setCommandOpen(false)}
        navItems={navItems.filter((n) => n.show).map((n) => ({ id: n.id, label: n.label }))}
        students={students}
        feePayments={feePayments}
        inquiries={inquiries}
        tests={tests}
        staffProfiles={staffProfiles}
        onNavigate={selectTab}
      />

      <OfflineIndicator />
      <ToastContainer toasts={toasts} onDismiss={dismissToast} />
      <ConfirmDialog options={confirmOptions} onCancel={() => setConfirmOptions(null)} />
    </div>
  );
}
