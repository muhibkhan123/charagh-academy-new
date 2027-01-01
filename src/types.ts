export type UserRole = 'super_admin' | 'teacher' | 'student';

export type TabId =
  | 'dashboard'
  | 'students'
  | 'inquiries'
  | 'attendance'
  | 'timetable'
  | 'fees'
  | 'finances'
  | 'hr_payroll'
  | 'assessments'
  | 'assignments'
  | 'notices'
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
  | 'inquiriesRead'
  | 'inquiriesWrite'
  | 'attendanceRead'
  | 'attendanceWrite'
  | 'timetableRead'
  | 'timetableWrite'
  | 'feesRead'
  | 'feesWrite'
  | 'hrRead'
  | 'hrWrite'
  | 'assessmentsRead'
  | 'assessmentsWrite'
  | 'assignmentsRead'
  | 'assignmentsWrite'
  | 'noticesRead'
  | 'noticesWrite'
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

// --- ADVANCED MODULES ---

export type InquirySource = 'Walk-in' | 'Phone Call' | 'WhatsApp' | 'Social Media' | 'Referral' | 'Website';
export type InquiryStatus = 'New' | 'Follow-up' | 'Trial Class' | 'Converted' | 'Lost';

export interface InquiryLead {
  id: number;
  name: string;
  phone: string;
  email?: string;
  course: string;
  source: InquirySource;
  status: InquiryStatus;
  followUpDate: string; // YYYY-MM-DD
  createdDate: string;
  notes?: string;
  assignedTo?: string;
  convertedStudentId?: number;
}

export type DayOfWeek = 'Mon' | 'Tue' | 'Wed' | 'Thu' | 'Fri' | 'Sat';

export interface TimetableSlot {
  id: number;
  course: string;
  batch: StudentBatch;
  days: DayOfWeek[];
  startTime: string; // HH:MM
  endTime: string;   // HH:MM
  room: string;
  instructor: string;
  topic?: string;
}

export interface AssignmentItem {
  id: number;
  title: string;
  course: string;
  dueDate: string; // YYYY-MM-DD
  maxMarks: number;
  instructions: string;
  createdBy: string;
  createdDate: string;
  attachmentUrl?: string;
}

export interface AssignmentSubmission {
  id: number;
  assignmentId: number;
  studentId: number;
  submittedDate: string;
  content: string;
  linkUrl?: string;
  marks?: number;
  feedback?: string;
  gradedBy?: string;
  status: 'Submitted' | 'Graded';
}

export type MaterialType = 'Notes' | 'Slides' | 'Video' | 'Worksheet' | 'Link';

export interface StudyMaterial {
  id: number;
  title: string;
  course: string;
  type: MaterialType;
  description: string;
  url?: string;
  uploadedBy: string;
  date: string;
}

export interface StaffProfile {
  id: number;
  userId?: number;
  name: string;
  designation: string;
  department: string;
  phone: string;
  cnic?: string;
  joiningDate: string;
  monthlySalary: number;
  bankDetails?: string;
  active: boolean;
}

export interface PayrollRecord {
  id: number;
  slipNo: string;
  staffId: number;
  staffName: string;
  designation: string;
  month: string; // YYYY-MM
  baseSalary: number;
  bonus: number;
  deductions: number;
  absentDays: number;
  netSalary: number;
  status: 'Pending' | 'Paid';
  paidDate?: string;
  method?: PaymentMethod;
  note?: string;
}

export interface FeeInstallment {
  id: number;
  studentId: number;
  label: string;
  amount: number;
  dueDate: string; // YYYY-MM-DD
  status: 'Pending' | 'Paid';
  paidDate?: string;
  receiptNo?: string;
}

export interface RecurringExpense {
  id: number;
  title: string;
  category: string;
  amount: number;
  dayOfMonth: number;
  lastPostedMonth?: string; // YYYY-MM
}

export type NoticeAudience = 'Everyone' | 'Students' | 'Faculty' | 'Course';
export type NoticePriority = 'Normal' | 'Important' | 'Urgent';

export interface AcademyNotice {
  id: number;
  title: string;
  body: string;
  audience: NoticeAudience;
  targetCourse?: string;
  priority: NoticePriority;
  pinned: boolean;
  date: string;
  author: string;
}

