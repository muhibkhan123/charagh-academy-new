import {
  AcademySettings,
  AssessmentTest,
  AttendanceRecord,
  AuditLog,
  CourseItem,
  FeePayment,
  LedgerTransaction,
  McqItem,
  PermissionKey,
  Permissions,
  Student,
  TestResult,
  UserAccount,
} from '../types';

export const DEFAULT_LOGO = '/assets/aistudio/icon-192_822eac8b.png';
export const VALID_LICENSE_KEY = 'TCA-BANNU-LICENSE-2026-FREE';

export const DEFAULT_ADMIN_PERMISSIONS: Permissions = {
  viewRevenue: true,
  studentsRead: true,
  studentsWrite: true,
  studentsDelete: true,
  inquiriesRead: true,
  inquiriesWrite: true,
  attendanceRead: true,
  attendanceWrite: true,
  timetableRead: true,
  timetableWrite: true,
  feesRead: true,
  feesWrite: true,
  hrRead: true,
  hrWrite: true,
  assessmentsRead: true,
  assessmentsWrite: true,
  assignmentsRead: true,
  assignmentsWrite: true,
  noticesRead: true,
  noticesWrite: true,
  reportsRead: true,
};

export const DEFAULT_TEACHER_PERMISSIONS: Permissions = {
  viewRevenue: false,
  studentsRead: true,
  studentsWrite: true,
  studentsDelete: false,
  inquiriesRead: true,
  inquiriesWrite: false,
  attendanceRead: true,
  attendanceWrite: true,
  timetableRead: true,
  timetableWrite: false,
  feesRead: false,
  feesWrite: false,
  hrRead: false,
  hrWrite: false,
  assessmentsRead: true,
  assessmentsWrite: true,
  assignmentsRead: true,
  assignmentsWrite: true,
  noticesRead: true,
  noticesWrite: true,
  reportsRead: true,
};

export const hasPerm = (user: UserAccount | null, permKey: PermissionKey): boolean => {
  if (!user) return false;
  if (user.role === 'super_admin') return true;
  if (!user.permissions) {
    return DEFAULT_TEACHER_PERMISSIONS[permKey] ?? false;
  }
  if (user.permissions[permKey] === undefined) {
    return DEFAULT_TEACHER_PERMISSIONS[permKey] ?? false;
  }
  return Boolean(user.permissions[permKey]);
};

export const todayISO = (): string => new Date().toISOString().split('T')[0];

export const formatCurrency = (amount: number): string => {
  const num = Number(amount) || 0;
  return `Rs. ${num.toLocaleString('en-PK')}`;
};

export const getStudentArrears = (student: Pick<Student, 'totalFee' | 'discount' | 'paid'>): number => {
  const net = (Number(student.totalFee) || 0) - (Number(student.discount) || 0);
  return Math.max(0, net - (Number(student.paid) || 0));
};

export const getStudentNetFee = (student: Pick<Student, 'totalFee' | 'discount'>): number => {
  return Math.max(0, (Number(student.totalFee) || 0) - (Number(student.discount) || 0));
};

export const getResultTotals = (r: TestResult) => {
  const obtained = (Number(r.score) || 0) + (Number(r.speechMarks) || 0);
  const max = (Number(r.total) || 0) + (Number(r.totalSpeechMax) || 0);
  const percentage = max > 0 ? Math.min(100, (obtained / max) * 100) : 0;
  return { obtained, max, percentage };
};

export const calculateGrade = (percentage: number): { grade: string; label: string; colorClass: string } => {
  if (percentage >= 90) return { grade: 'A+', label: 'Distinction', colorClass: 'text-emerald-700' };
  if (percentage >= 80) return { grade: 'A', label: 'Excellent', colorClass: 'text-emerald-700' };
  if (percentage >= 70) return { grade: 'B', label: 'Good', colorClass: 'text-blue-700' };
  if (percentage >= 60) return { grade: 'C', label: 'Satisfactory', colorClass: 'text-amber-700' };
  if (percentage >= 50) return { grade: 'D', label: 'Pass', colorClass: 'text-amber-700' };
  return { grade: 'F', label: 'Fail', colorClass: 'text-rose-700' };
};

export const computeDenseRanks = (results: TestResult[]): Record<number, number> => {
  const ranks: Record<number, number> = {};
  const testIds = Array.from(new Set(results.map((r) => r.testId)));

  testIds.forEach((tId) => {
    const forTest = results
      .filter((r) => r.testId === tId)
      .sort((a, b) => getResultTotals(b).obtained - getResultTotals(a).obtained);

    let currentRank = 1;
    let prevScore: number | null = null;

    forTest.forEach((r) => {
      const { obtained } = getResultTotals(r);
      if (prevScore !== null && obtained < prevScore) {
        currentRank += 1;
      }
      ranks[r.id] = currentRank;
      prevScore = obtained;
    });
  });

  return ranks;
};

export const shuffleArray = <T,>(array: T[]): T[] => {
  const arr = [...array];
  for (let i = arr.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [arr[i], arr[j]] = [arr[j], arr[i]];
  }
  return arr;
};

export const loadStorage = <T,>(key: string, fallback: T): T => {
  try {
    const saved = localStorage.getItem(key);
    if (!saved) return fallback;
    return JSON.parse(saved) as T;
  } catch {
    return fallback;
  }
};

export const escapeCsvCell = (value: string | number | undefined | null): string => {
  const str = String(value ?? '');
  if (/[",\n\r]/.test(str)) {
    return `"${str.replace(/"/g, '""')}"`;
  }
  return str;
};

export const downloadCSV = (filename: string, headers: string[], rows: (string | number | undefined | null)[][]): void => {
  const lines = [
    headers.map(escapeCsvCell).join(','),
    ...rows.map((row) => row.map(escapeCsvCell).join(',')),
  ];
  const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
};

export const downloadJSON = (filename: string, data: unknown): void => {
  const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
};

export const copyToClipboard = async (text: string): Promise<boolean> => {
  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch {
    try {
      const textarea = document.createElement('textarea');
      textarea.value = text;
      textarea.style.position = 'fixed';
      textarea.style.opacity = '0';
      document.body.appendChild(textarea);
      textarea.select();
      const ok = document.execCommand('copy');
      document.body.removeChild(textarea);
      return ok;
    } catch {
      return false;
    }
  }
};

export const normalizeCourses = (raw: unknown): CourseItem[] => {
  if (!Array.isArray(raw)) return [];
  const mapped: (CourseItem | null)[] = raw.map((item, idx) => {
    if (typeof item === 'string') {
      return {
        id: `course-${idx + 1}-${item.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`,
        name: item,
        defaultFee: 15000,
        duration: '3 Months',
        schedule: 'Mon–Fri · 9:00 AM',
      };
    }
    if (item && typeof item === 'object' && 'name' in item) {
      const obj = item as Partial<CourseItem>;
      return {
        id: obj.id || `course-${Date.now()}-${idx}`,
        name: String(obj.name),
        defaultFee: Number(obj.defaultFee) || 15000,
        duration: obj.duration || '3 Months',
        schedule: obj.schedule || 'Mon–Fri · 9:00 AM',
        instructor: obj.instructor || '',
        description: obj.description || '',
      };
    }
    return null;
  });
  return mapped.filter((c): c is CourseItem => c !== null);
};

export interface BackupPayload {
  settings?: Partial<AcademySettings>;
  users?: UserAccount[];
  students?: Student[];
  subjects?: unknown;
  courses?: unknown;
  mcqBank?: McqItem[];
  tests?: AssessmentTest[];
  testResults?: TestResult[];
  transactions?: LedgerTransaction[];
  feePayments?: FeePayment[];
  attendance?: AttendanceRecord[];
  inquiries?: unknown[];
  timetable?: unknown[];
  assignments?: unknown[];
  submissions?: unknown[];
  studyMaterials?: unknown[];
  staffProfiles?: unknown[];
  payrollRecords?: unknown[];
  installments?: unknown[];
  recurringExpenses?: unknown[];
  notices?: unknown[];
  logs?: AuditLog[];
  backupDate?: string;
}

export const currentMonthKey = (): string => new Date().toISOString().slice(0, 7);

export const timeRangesOverlap = (
  startA: string,
  endA: string,
  startB: string,
  endB: string
): boolean => {
  return startA < endB && startB < endA;
};

export const parseStudentCsv = (
  csvText: string,
  defaultCourse: string,
  startingId: number
): Omit<Student, 'id'>[] => {
  const lines = csvText
    .split(/\r?\n/)
    .map((l) => l.trim())
    .filter(Boolean);
  if (lines.length < 2) return [];

  const splitLine = (line: string): string[] => {
    const out: string[] = [];
    let cur = '';
    let inQuotes = false;
    for (let i = 0; i < line.length; i++) {
      const ch = line[i];
      if (ch === '"') {
        if (inQuotes && line[i + 1] === '"') {
          cur += '"';
          i++;
        } else {
          inQuotes = !inQuotes;
        }
      } else if (ch === ',' && !inQuotes) {
        out.push(cur.trim());
        cur = '';
      } else {
        cur += ch;
      }
    }
    out.push(cur.trim());
    return out;
  };

  const headers = splitLine(lines[0]).map((h) => h.toLowerCase());
  const findIdx = (keys: string[]) => headers.findIndex((h) => keys.some((k) => h.includes(k)));

  const nameIdx = findIdx(['student name', 'name']);
  const fnameIdx = findIdx(['father', 'fname']);
  const phoneIdx = findIdx(['phone', 'mobile', 'contact']);
  const genderIdx = findIdx(['gender']);
  const courseIdx = findIdx(['course', 'category', 'subject']);
  const durationIdx = findIdx(['duration']);
  const totalFeeIdx = findIdx(['total fee', 'totalfee', 'gross']);
  const discountIdx = findIdx(['discount']);
  const paidIdx = findIdx(['paid']);
  const dateIdx = findIdx(['enroll', 'date']);
  const batchIdx = findIdx(['batch', 'shift']);

  if (nameIdx === -1) return [];

  const results: Omit<Student, 'id'>[] = [];
  for (let i = 1; i < lines.length; i++) {
    const cols = splitLine(lines[i]);
    const name = cols[nameIdx];
    if (!name) continue;
    const rawGender = genderIdx !== -1 ? cols[genderIdx] : 'Male';
    const gender: Student['gender'] =
      rawGender?.toLowerCase() === 'female' ? 'Female' : rawGender?.toLowerCase() === 'other' ? 'Other' : 'Male';
    const rawBatch = batchIdx !== -1 ? cols[batchIdx] : 'Morning';
    const batch: Student['batch'] =
      rawBatch === 'Afternoon' || rawBatch === 'Evening' || rawBatch === 'Weekend' ? rawBatch : 'Morning';

    void startingId;
    results.push({
      name,
      fname: (fnameIdx !== -1 && cols[fnameIdx]) || 'Guardian',
      phone: (phoneIdx !== -1 && cols[phoneIdx]) || '',
      gender,
      category: (courseIdx !== -1 && cols[courseIdx]) || defaultCourse,
      duration: (durationIdx !== -1 && cols[durationIdx]) || '3 Months',
      batch,
      totalFee: totalFeeIdx !== -1 ? Math.max(0, Number(cols[totalFeeIdx]) || 0) : 15000,
      discount: discountIdx !== -1 ? Math.max(0, Number(cols[discountIdx]) || 0) : 0,
      paid: paidIdx !== -1 ? Math.max(0, Number(cols[paidIdx]) || 0) : 0,
      enrollDate: (dateIdx !== -1 && cols[dateIdx]) || todayISO(),
      status: 'Active',
    });
  }
  return results;
};
