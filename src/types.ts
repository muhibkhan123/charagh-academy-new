export type UserRole = 'super_admin' | 'teacher' | 'student';

export type TabId =
  | 'dashboard'
  | 'students'
  | 'attendance'
  | 'fees'
  | 'finances'
  | 'assessments'
  | 'reports'
  | 'profile'
  | 'settings'
  | 'logs'
  | 'student_portal';

export type PermissionKey =
  | 'viewRevenue'
  | 'studentsRead'
  | 'studentsWrite'
  | 'studentsDelete'
  | 'attendanceRead'
  | 'attendanceWrite'
  | 'feesRead'
  | 'feesWrite'
  | 'assessmentsRead'
  | 'assessmentsWrite'
  | 'reportsRead';

export type Permissions = Record<PermissionKey, boolean>;

export interface UserAccount {
  id: number;
  username: string;
  password: string;
  role: UserRole;
  name: string;
  email?: string;
  phone?: string;
  category?: string;
  studentId?: number;
  active?: boolean;
  permissions?: Partial<Permissions>;
}

export interface AcademySettings {
  name: string;
  tagline: string;
  address: string;
  email: string;
  mobile: string;
  logo: string;
  recoveryKey?: string;
}

export interface CourseItem {
  id: string;
  name: string;
  defaultFee: number;
  duration: string;
  schedule: string;
  instructor?: string;
  description?: string;
}

export type StudentStatus = 'Active' | 'Completed' | 'Suspended' | 'Dropped';
export type StudentBatch = 'Morning' | 'Afternoon' | 'Evening' | 'Weekend';

export interface Student {
  id: number;
  name: string;
  fname: string;
  phone: string;
  guardianPhone?: string;
  cnic?: string;
  address?: string;
  gender: 'Male' | 'Female' | 'Other';
  category: string;
  duration: string;
  batch?: StudentBatch;
  totalFee: number;
  discount: number;
  paid: number;
  enrollDate: string;
  status: StudentStatus;
  photo?: string;
  notes?: string;
}

export type PaymentMethod = 'Cash' | 'Bank Transfer' | 'JazzCash' | 'EasyPaisa' | 'Cheque';

export interface FeePayment {
  id: number;
  receiptNo: string;
  studentId: number;
  studentName: string;
  course: string;
  amount: number;
  method: PaymentMethod;
  date: string; // YYYY-MM-DD
  timestamp: string;
  note?: string;
  receivedBy: string;
  arrearsAfter: number;
}

export type AttendanceStatus = 'Present' | 'Absent' | 'Late' | 'Leave';

export interface AttendanceRecord {
  id: string; // `${date}_${studentId}`
  date: string; // YYYY-MM-DD
  studentId: number;
  course: string;
  status: AttendanceStatus;
  note?: string;
  markedBy: string;
}

export interface McqItem {
  id: number;
  subject: string;
  q: string;
  options: string[];
  correct: number;
}

export interface TestQuestion {
  q: string;
  options: string[];
  correct: number;
  marks: number;
}

export interface AssessmentTest {
  id: number;
  title: string;
  category: string;
  startDate: string;
  startTime: string;
  endDate: string;
  endTime: string;
  timePerQuestion: number;
  isPublished: boolean;
  enforceWindow: boolean;
  shuffleQuestions?: boolean;
  shuffleOptions?: boolean;
  showAnswersAfterSubmit?: boolean;
  passingPercentage?: number;
  speechMaxMarks?: number;
  questions: TestQuestion[];
}

export interface AnswerReviewItem {
  question: string;
  options: string[];
  correct: number;
  selected: number | null;
  marks: number;
}

export interface TestResult {
  id: number;
  testId: number;
  testTitle: string;
  studentId: number;
  score: number;
  total: number;
  speechMarks: number;
  totalSpeechMax: number;
  speechCategory?: string;
  speechDescription?: string;
  date: string;
  answers?: AnswerReviewItem[];
}

export interface LedgerTransaction {
  id: number;
  type: 'income' | 'expense';
  amount: number;
  category: string;
  description: string;
  date: string;
  referenceReceipt?: string;
}

export type LogType = 'info' | 'success' | 'warning' | 'error';

export interface AuditLog {
  id: number;
  action: string;
  user: string;
  time: string;
  type: LogType;
}

export interface ToastMessage {
  id: number;
  text: string;
  type: 'success' | 'error' | 'warning' | 'info';
}

export interface ConfirmOptions {
  title: string;
  message: string;
  confirmLabel?: string;
  danger?: boolean;
  onConfirm: () => void;
}
