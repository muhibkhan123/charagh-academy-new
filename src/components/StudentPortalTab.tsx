import React, { useEffect, useMemo, useState } from 'react';
import { Award, BookOpen, Calendar, CheckCircle2, Clock, ExternalLink, FileText, Pin, Printer, XCircle } from 'lucide-react';
import {
  AcademyNotice,
  AcademySettings,
  AnswerReviewItem,
  AssessmentTest,
  AssignmentItem,
  AssignmentSubmission,
  AttendanceRecord,
  ConfirmOptions,
  CourseItem,
  FeeInstallment,
  FeePayment,
  LogType,
  Student,
  StudyMaterial,
  TestResult,
  TimetableSlot,
  UserAccount,
} from '../types';
import {
  calculateGrade,
  computeDenseRanks,
  formatCurrency,
  getResultTotals,
  getStudentArrears,
  shuffleArray,
  todayISO,
} from '../utils/helpers';
import { EmptyState, Modal, StatCard } from './UI';
import { PaymentReceiptModal, ResultCertificateModal } from './PrintViews';

interface PreparedQuestion {
  q: string;
  options: string[];
  correct: number;
  marks: number;
}

export const StudentPortalTab: React.FC<{
  currentUser: UserAccount;
  students: Student[];
  courses: CourseItem[];
  tests: AssessmentTest[];
  testResults: TestResult[];
  setTestResults: React.Dispatch<React.SetStateAction<TestResult[]>>;
  feePayments: FeePayment[];
  installments?: FeeInstallment[];
  attendance: AttendanceRecord[];
  timetable?: TimetableSlot[];
  assignments?: AssignmentItem[];
  submissions?: AssignmentSubmission[];
  setSubmissions?: React.Dispatch<React.SetStateAction<AssignmentSubmission[]>>;
  studyMaterials?: StudyMaterial[];
  notices?: AcademyNotice[];
  settings: AcademySettings;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  currentUser,
  students,
  courses,
  tests,
  testResults,
  setTestResults,
  feePayments,
  installments = [],
  attendance,
  timetable = [],
  assignments = [],
  submissions = [],
  setSubmissions,
  studyMaterials = [],
  notices = [],
  settings,
  logActivity,
  notify,
  confirmAction,
}) => {
  const student = students.find((s) => s.id === currentUser.studentId);

  const [activeTest, setActiveTest] = useState<{
    test: AssessmentTest;
    questions: PreparedQuestion[];
  } | null>(null);
  const [currentIdx, setCurrentIdx] = useState(0);
  const [answers, setAnswers] = useState<(number | null)[]>([]);
  const [timeLeft, setTimeLeft] = useState(0);

  const [receiptModal, setReceiptModal] = useState<FeePayment | null>(null);
  const [certModal, setCertModal] = useState<{ result: TestResult; mode: 'transcript' | 'certificate' } | null>(null);
  const [reviewResult, setReviewResult] = useState<TestResult | null>(null);
  const [submitTarget, setSubmitTarget] = useState<AssignmentItem | null>(null);
  const [subContent, setSubContent] = useState('');
  const [subLink, setSubLink] = useState('');

  const ranksMap = useMemo(() => computeDenseRanks(testResults), [testResults]);

  useEffect(() => {
    if (!activeTest) return;
    setTimeLeft(activeTest.test.timePerQuestion || 60);
  }, [activeTest, currentIdx]);

  useEffect(() => {
    if (!activeTest) return;
    if (timeLeft <= 0) {
      if (currentIdx + 1 < activeTest.questions.length) {
        setCurrentIdx((i) => i + 1);
      } else {
        finalizeQuiz(activeTest.test, activeTest.questions, answers);
      }
      return;
    }
    const timer = window.setTimeout(() => setTimeLeft((t) => t - 1), 1000);
    return () => window.clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [timeLeft, activeTest, currentIdx]);

  if (!student) {
    return (
      <div className="bg-white border border-rose-200 rounded-xl p-8 text-center">
        <p className="text-sm font-semibold text-rose-700">Student profile could not be found.</p>
        <p className="text-xs text-slate-500 mt-1">Please contact the academy administrator.</p>
      </div>
    );
  }

  const courseInfo = courses.find((c) => c.name === student.category);
  const arrears = getStudentArrears(student);
  const myReceipts = feePayments.filter((p) => p.studentId === student.id);
  const myAttendance = attendance.filter((a) => a.studentId === student.id).sort((a, b) => b.date.localeCompare(a.date));
  const attendedCount = myAttendance.filter((a) => a.status === 'Present' || a.status === 'Late').length;
  const attendancePct = myAttendance.length > 0 ? (attendedCount / myAttendance.length) * 100 : null;

  const myTests = tests.filter((t) => t.category === student.category && t.isPublished);
  const myResults = testResults.filter((r) => r.studentId === student.id);
  const awardsCount = myResults.filter((r) => getResultTotals(r).percentage >= 80).length;
  const today = todayISO();

  const myNotices = notices
    .filter(
      (n) =>
        n.audience === 'Everyone' ||
        n.audience === 'Students' ||
        (n.audience === 'Course' && n.targetCourse === student.category)
    )
    .sort((a, b) => (a.pinned !== b.pinned ? (a.pinned ? -1 : 1) : b.date.localeCompare(a.date)))
    .slice(0, 3);

  const mySchedule = timetable.filter(
    (slot) => slot.course === student.category && (!student.batch || slot.batch === student.batch)
  );
  const myAssignments = assignments
    .filter((a) => a.course === student.category)
    .sort((a, b) => b.dueDate.localeCompare(a.dueDate));
  const myMaterials = studyMaterials
    .filter((m) => m.course === student.category)
    .sort((a, b) => b.date.localeCompare(a.date));
  const myInstallments = installments
    .filter((i) => i.studentId === student.id)
    .sort((a, b) => a.dueDate.localeCompare(b.dueDate));

  const isSafeUrl = (url?: string) =>
    Boolean(url && (/^https?:\/\//i.test(url) || url.startsWith('/')));

  const isTestWindowOpen = (test: AssessmentTest): boolean => {
    if (!test.enforceWindow) return true;
    const now = Date.now();
    const start = new Date(`${test.startDate}T${test.startTime}`).getTime();
    const end = new Date(`${test.endDate}T${test.endTime}`).getTime();
    return now >= start && now <= end;
  };

  const startQuiz = (test: AssessmentTest) => {
    let qs: PreparedQuestion[] = test.questions.map((q) => {
      if (!test.shuffleOptions) return { q: q.q, options: [...q.options], correct: q.correct, marks: q.marks };
      const indexed = q.options.map((text, idx) => ({ text, isCorrect: idx === q.correct }));
      const shuffled = shuffleArray(indexed);
      return {
        q: q.q,
        options: shuffled.map((x) => x.text),
        correct: shuffled.findIndex((x) => x.isCorrect),
        marks: q.marks,
      };
    });
    if (test.shuffleQuestions !== false) {
      qs = shuffleArray(qs);
    }
    setActiveTest({ test, questions: qs });
    setCurrentIdx(0);
    setAnswers(new Array(qs.length).fill(null));
    setTimeLeft(test.timePerQuestion || 60);
  };

  const finalizeQuiz = (
    test: AssessmentTest,
    qs: PreparedQuestion[],
    selectedArr: (number | null)[]
  ) => {
    let obtained = 0;
    let total = 0;
    const reviewItems: AnswerReviewItem[] = qs.map((q, idx) => {
      const sel = selectedArr[idx];
      const marks = Number(q.marks) || 1;
      total += marks;
      if (sel !== null && sel === q.correct) obtained += marks;
      return {
        question: q.q,
        options: q.options,
        correct: q.correct,
        selected: sel,
        marks,
      };
    });

    const result: TestResult = {
      id: Date.now(),
      testId: test.id,
      testTitle: test.title,
      studentId: student.id,
      score: obtained,
      total,
      speechMarks: 0,
      totalSpeechMax: Number(test.speechMaxMarks) || 0,
      date: new Date().toISOString().split('T')[0],
      answers: test.showAnswersAfterSubmit ? reviewItems : undefined,
    };

    setTestResults((prev) => [result, ...prev]);
    logActivity(`Completed "${test.title}" with score ${obtained}/${total}`, 'success');
    notify(`Submitted! You scored ${obtained} out of ${total}.`, 'success');
    setActiveTest(null);
  };

  if (activeTest) {
    const q = activeTest.questions[currentIdx];
    const progress = ((currentIdx + 1) / activeTest.questions.length) * 100;
    const selected = answers[currentIdx];

    return (
      <div className="max-w-2xl mx-auto space-y-4">
        <div className="bg-white border border-slate-200 rounded-xl p-6 space-y-6">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h3 className="text-lg font-bold text-slate-900">{activeTest.test.title}</h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Question {currentIdx + 1} of {activeTest.questions.length} · {q.marks} marks
              </p>
            </div>
            <div className="flex items-center gap-3">
              <span
                className={`inline-flex items-center gap-1.5 font-mono text-sm font-bold px-3 py-1 rounded-lg tabular-nums ${
                  timeLeft <= 10 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-100 text-slate-800'
                }`}
              >
                <Clock size={14} /> {timeLeft}s
              </span>
              <button
                type="button"
                onClick={() =>
                  confirmAction({
                    title: 'Exit assessment?',
                    message: 'Exiting now will discard your current attempt without saving a score.',
                    confirmLabel: 'Exit Quiz',
                    danger: true,
                    onConfirm: () => setActiveTest(null),
                  })
                }
                className="text-xs font-semibold text-slate-500 hover:text-rose-700"
              >
                Exit
              </button>
            </div>
          </div>

          <div className="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
            <div className="h-full bg-navy-900 transition-all duration-300" style={{ width: `${progress}%` }} />
          </div>

          {/* Question status indicators */}
          <div className="flex flex-wrap gap-1.5">
            {activeTest.questions.map((_, i) => (
              <span
                key={i}
                className={`h-6 w-6 rounded text-[11px] font-mono font-semibold flex items-center justify-center ${
                  i === currentIdx
                    ? 'bg-navy-900 text-white'
                    : answers[i] !== null
                      ? 'bg-emerald-100 text-emerald-800'
                      : 'bg-slate-100 text-slate-500'
                }`}
              >
                {i + 1}
              </span>
            ))}
          </div>

          <h4 className="text-lg font-bold text-slate-900 leading-snug">{q.q}</h4>

          <div className="space-y-2.5">
            {q.options.map((opt, oi) => {
              const isSelected = selected === oi;
              return (
                <button
                  key={oi}
                  type="button"
                  onClick={() => {
                    const next = [...answers];
                    next[currentIdx] = oi;
                    setAnswers(next);
                  }}
                  className={`w-full text-left px-4 py-3 rounded-xl border text-sm font-medium transition-colors flex items-center justify-between gap-3 ${
                    isSelected
                      ? 'border-navy-900 bg-blue-50/70 text-navy-900'
                      : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                  }`}
                >
                  <span>
                    <span className="font-mono font-semibold mr-2">{String.fromCharCode(65 + oi)}.</span>
                    {opt}
                  </span>
                  <span
                    className={`h-4 w-4 rounded-full border shrink-0 flex items-center justify-center ${
                      isSelected ? 'border-navy-900 bg-navy-900' : 'border-slate-300'
                    }`}
                  >
                    {isSelected && <span className="h-1.5 w-1.5 rounded-full bg-white" />}
                  </span>
                </button>
              );
            })}
          </div>

          <div className="flex items-center justify-between pt-4 border-t border-slate-200">
            <span className="text-xs text-slate-500">
              {selected === null ? 'Select an option or advance to skip.' : 'Answer selected.'}
            </span>
            <button
              type="button"
              onClick={() => {
                if (currentIdx + 1 < activeTest.questions.length) {
                  setCurrentIdx((i) => i + 1);
                } else {
                  finalizeQuiz(activeTest.test, activeTest.questions, answers);
                }
              }}
              className="px-5 py-2.5 bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold rounded-lg"
            >
              {currentIdx + 1 === activeTest.questions.length ? 'Submit Assessment' : 'Next Question'}
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Welcome, {student.name}</h2>
        <p className="text-sm text-slate-500 mt-0.5">
          Reg ID #{student.id} · {student.category} · {student.batch || 'Morning'} Batch
          {courseInfo?.schedule ? ` · ${courseInfo.schedule}` : ''}
        </p>
      </div>

      {/* KPI Strip */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard label="Total Fee Paid" value={formatCurrency(student.paid)} tone="positive" />
        <StatCard
          label="Remaining Dues"
          value={arrears <= 0 ? 'Cleared' : formatCurrency(arrears)}
          detail={arrears <= 0 ? 'Account in good standing' : 'Pay at accounts office'}
          tone={arrears <= 0 ? 'positive' : 'danger'}
        />
        <StatCard
          label="Attendance"
          value={attendancePct === null ? 'N/A' : `${attendancePct.toFixed(0)}%`}
          detail={myAttendance.length > 0 ? `${attendedCount} of ${myAttendance.length} sessions` : 'No records yet'}
          tone={attendancePct !== null && attendancePct < 75 ? 'danger' : 'default'}
          progress={attendancePct ?? 0}
        />
        <StatCard
          label="Merit Awards"
          value={String(awardsCount)}
          detail="Scored 80% or higher"
          tone={awardsCount > 0 ? 'positive' : 'default'}
        />
      </div>

      {/* Notices Banner */}
      {myNotices.length > 0 && (
        <div className="bg-gold-50/70 border border-gold-400/40 rounded-xl p-4 space-y-2.5">
          {myNotices.map((n) => (
            <div key={n.id} className="flex items-start gap-2.5">
              <Pin size={14} className="text-gold-600 shrink-0 mt-0.5" />
              <div className="min-w-0">
                <p className="text-xs font-bold text-slate-900">
                  {n.title}{' '}
                  <span className="font-normal text-slate-500">· {n.date}{n.priority !== 'Normal' ? ` · ${n.priority}` : ''}</span>
                </p>
                <p className="text-xs text-slate-600 mt-0.5">{n.body}</p>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Assessments & Results */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200">
            <h3 className="text-base font-bold text-slate-900">Available Assessments</h3>
          </div>
          <div className="divide-y divide-slate-100">
            {myTests.filter((t) => !myResults.some((r) => r.testId === t.id)).length === 0 ? (
              <EmptyState title="No pending assessments" description="New tests assigned to your course will appear here." />
            ) : (
              myTests
                .filter((t) => !myResults.some((r) => r.testId === t.id))
                .map((test) => {
                  const open = isTestWindowOpen(test);
                  return (
                    <div key={test.id} className="p-5 flex items-center justify-between gap-4">
                      <div className="min-w-0">
                        <h4 className="font-semibold text-slate-900">{test.title}</h4>
                        <p className="text-xs text-slate-500 mt-1 tabular-nums">
                          {test.questions.length} MCQs · {test.timePerQuestion}s / question ·{' '}
                          {test.enforceWindow ? `${test.startDate} to ${test.endDate}` : 'Open anytime'}
                        </p>
                      </div>
                      <button
                        type="button"
                        disabled={!open}
                        onClick={() => startQuiz(test)}
                        className={`px-4 py-2 rounded-lg text-xs font-semibold shrink-0 whitespace-nowrap ${
                          open ? 'bg-navy-900 text-white hover:bg-navy-800' : 'bg-slate-100 text-slate-400'
                        }`}
                      >
                        {open ? 'Start Quiz' : 'Closed'}
                      </button>
                    </div>
                  );
                })
            )}
          </div>
        </div>

        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200">
            <h3 className="text-base font-bold text-slate-900">My Results & Certificates</h3>
          </div>
          <div className="divide-y divide-slate-100">
            {myResults.length === 0 ? (
              <EmptyState title="No completed tests yet" description="Your scores, grades, and certificates appear after submission." />
            ) : (
              myResults.map((r) => {
                const { obtained, max, percentage } = getResultTotals(r);
                const g = calculateGrade(percentage);
                return (
                  <div key={r.id} className="p-5 space-y-2.5">
                    <div className="flex items-start justify-between gap-3">
                      <div>
                        <h4 className="font-semibold text-slate-900 text-sm">{r.testTitle}</h4>
                        <p className="text-xs text-slate-500 mt-0.5 tabular-nums">
                          {r.date} · Rank #{ranksMap[r.id] || '—'} ·{' '}
                          <span className={`font-semibold ${g.colorClass}`}>Grade {g.grade}</span>
                        </p>
                      </div>
                      <div className="text-right tabular-nums shrink-0">
                        <div className="font-mono font-bold text-sm text-navy-900">{obtained}/{max}</div>
                        <div className="text-[11px] text-slate-500">{percentage.toFixed(0)}%</div>
                      </div>
                    </div>
                    {r.speechDescription && (
                      <p className="text-xs text-slate-600 bg-slate-50 px-3 py-2 rounded-lg">
                        <strong>Speech ({r.speechCategory}):</strong> {r.speechDescription}
                      </p>
                    )}
                    <div className="flex flex-wrap items-center gap-2 pt-1">
                      <button
                        type="button"
                        onClick={() => setCertModal({ result: r, mode: 'transcript' })}
                        className="px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-md hover:bg-slate-50"
                      >
                        Result Card
                      </button>
                      <button
                        type="button"
                        onClick={() => setCertModal({ result: r, mode: 'certificate' })}
                        className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-gold-600 bg-gold-50 border border-gold-400/50 rounded-md"
                      >
                        <Award size={12} /> Certificate
                      </button>
                      {r.answers && r.answers.length > 0 && (
                        <button
                          type="button"
                          onClick={() => setReviewResult(r)}
                          className="text-xs font-semibold text-navy-900 hover:underline ml-auto"
                        >
                          Review Answers
                        </button>
                      )}
                    </div>
                  </div>
                );
              })
            )}
          </div>
        </div>
      </div>

      {/* Fee Receipts & Attendance */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200">
            <h3 className="text-base font-bold text-slate-900">Payment Receipts</h3>
          </div>
          {myReceipts.length === 0 ? (
            <EmptyState title="No receipts recorded" description="Receipts issued by the accounts office will appear here." />
          ) : (
            <div className="divide-y divide-slate-100 text-xs tabular-nums">
              {myReceipts.map((p) => (
                <div key={p.id} className="px-5 py-3 flex items-center justify-between gap-3">
                  <div>
                    <div className="font-mono font-semibold text-slate-900">{p.receiptNo}</div>
                    <div className="text-slate-500">{p.date} · {p.method}</div>
                  </div>
                  <div className="flex items-center gap-3">
                    <span className="font-mono font-bold text-emerald-700">{formatCurrency(p.amount)}</span>
                    <button
                      type="button"
                      onClick={() => setReceiptModal(p)}
                      className="inline-flex items-center gap-1 px-2.5 py-1 border border-slate-300 rounded-md text-slate-700 hover:bg-slate-50 font-semibold"
                    >
                      <Printer size={12} /> Print
                    </button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200">
            <h3 className="text-base font-bold text-slate-900">Recent Attendance</h3>
          </div>
          {myAttendance.length === 0 ? (
            <EmptyState title="No attendance entries" description="Daily class attendance marked by your instructor appears here." />
          ) : (
            <div className="divide-y divide-slate-100 text-xs tabular-nums">
              {myAttendance.slice(0, 8).map((a) => {
                const color =
                  a.status === 'Present'
                    ? 'text-emerald-700'
                    : a.status === 'Absent'
                      ? 'text-rose-700'
                      : a.status === 'Late'
                        ? 'text-amber-700'
                        : 'text-navy-700';
                return (
                  <div key={a.id} className="px-5 py-3 flex items-center justify-between gap-3">
                    <span className="font-mono text-slate-700">{a.date}</span>
                    <span className="text-slate-500 truncate flex-1">{a.note || ''}</span>
                    <span className={`font-semibold ${color}`}>{a.status}</span>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* Schedule & Installments */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200 flex items-center gap-2">
            <Calendar size={16} className="text-navy-900" />
            <h3 className="text-base font-bold text-slate-900">My Class Schedule</h3>
          </div>
          {mySchedule.length === 0 ? (
            <EmptyState title="No schedule posted" description="Your weekly class timetable will appear here once published." />
          ) : (
            <div className="divide-y divide-slate-100 text-xs">
              {mySchedule.map((slot) => (
                <div key={slot.id} className="px-5 py-3.5 flex items-center justify-between gap-3">
                  <div>
                    <p className="font-bold text-slate-900">{slot.topic || slot.course}</p>
                    <p className="text-slate-500 mt-0.5">{slot.days.join(', ')} · {slot.room} · {slot.instructor}</p>
                  </div>
                  <span className="font-mono font-semibold text-navy-900 shrink-0 tabular-nums">
                    {slot.startTime}–{slot.endTime}
                  </span>
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200">
            <h3 className="text-base font-bold text-slate-900">Fee Installment Plan</h3>
          </div>
          {myInstallments.length === 0 ? (
            <EmptyState title="No installments scheduled" description="Scheduled payment milestones from the accounts office appear here." />
          ) : (
            <div className="divide-y divide-slate-100 text-xs tabular-nums">
              {myInstallments.map((inst) => {
                const isOverdue = inst.status === 'Pending' && inst.dueDate < today;
                return (
                  <div key={inst.id} className="px-5 py-3.5 flex items-center justify-between gap-3">
                    <div>
                      <p className="font-semibold text-slate-900">{inst.label}</p>
                      <p className={`font-mono mt-0.5 ${isOverdue ? 'text-rose-700 font-bold' : 'text-slate-500'}`}>
                        Due {inst.dueDate}{isOverdue ? ' (Overdue)' : ''}
                      </p>
                    </div>
                    <div className="text-right">
                      <p className="font-mono font-bold text-slate-900">{formatCurrency(inst.amount)}</p>
                      <p className={`font-semibold ${inst.status === 'Paid' ? 'text-emerald-700' : isOverdue ? 'text-rose-700' : 'text-amber-700'}`}>
                        {inst.status === 'Paid' ? `Paid (${inst.receiptNo || inst.paidDate})` : isOverdue ? 'Overdue' : 'Pending'}
                      </p>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* Assignments & Study Materials */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200 flex items-center gap-2">
            <FileText size={16} className="text-navy-900" />
            <h3 className="text-base font-bold text-slate-900">My Assignments</h3>
          </div>
          {myAssignments.length === 0 ? (
            <EmptyState title="No assignments yet" description="Homework and lab tasks posted by your instructor will appear here." />
          ) : (
            <div className="divide-y divide-slate-100">
              {myAssignments.map((a) => {
                const sub = submissions.find((s) => s.assignmentId === a.id && s.studentId === student.id);
                return (
                  <div key={a.id} className="p-5 space-y-2">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <h4 className="font-bold text-slate-900 text-sm">{a.title}</h4>
                        <p className="text-xs text-slate-500 mt-0.5 tabular-nums">
                          Due {a.dueDate} · {a.maxMarks} marks
                        </p>
                      </div>
                      {sub ? (
                        <span className={`text-xs font-semibold shrink-0 ${sub.status === 'Graded' ? 'text-emerald-700' : 'text-navy-700'}`}>
                          {sub.status === 'Graded' ? `${sub.marks}/${a.maxMarks}` : 'Submitted'}
                        </span>
                      ) : setSubmissions ? (
                        <button
                          type="button"
                          onClick={() => {
                            setSubContent('');
                            setSubLink('');
                            setSubmitTarget(a);
                          }}
                          className="px-3 py-1.5 text-xs font-semibold text-white bg-navy-900 hover:bg-navy-800 rounded-lg shrink-0"
                        >
                          Submit
                        </button>
                      ) : null}
                    </div>
                    <p className="text-xs text-slate-600">{a.instructions}</p>
                    {sub?.feedback && (
                      <p className="text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">
                        <strong>Feedback:</strong> {sub.feedback}
                      </p>
                    )}
                  </div>
                );
              })}
            </div>
          )}
        </div>

        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200 flex items-center gap-2">
            <BookOpen size={16} className="text-navy-900" />
            <h3 className="text-base font-bold text-slate-900">Study Materials</h3>
          </div>
          {myMaterials.length === 0 ? (
            <EmptyState title="No study materials" description="Course notes, slides, and resource links appear here." />
          ) : (
            <div className="divide-y divide-slate-100">
              {myMaterials.map((m) => (
                <div key={m.id} className="px-5 py-4 flex items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="text-[11px] font-semibold text-navy-800">{m.type} · {m.date}</p>
                    <h4 className="font-bold text-slate-900 text-sm mt-0.5">{m.title}</h4>
                    <p className="text-xs text-slate-600 mt-1">{m.description}</p>
                  </div>
                  {isSafeUrl(m.url) && (
                    <a
                      href={m.url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-navy-900 bg-slate-100 hover:bg-slate-200 rounded-lg shrink-0"
                    >
                      Open <ExternalLink size={12} />
                    </a>
                  )}
                </div>
              ))}
            </div>
          )}
        </div>
      </div>

      {receiptModal && (
        <PaymentReceiptModal receipt={receiptModal} settings={settings} onClose={() => setReceiptModal(null)} />
      )}

      {certModal && (
        <ResultCertificateModal
          mode={certModal.mode}
          result={certModal.result}
          student={student}
          rank={ranksMap[certModal.result.id]}
          settings={settings}
          onClose={() => setCertModal(null)}
        />
      )}

      {reviewResult && reviewResult.answers && (
        <Modal
          title="Answer Review"
          subtitle={reviewResult.testTitle}
          onClose={() => setReviewResult(null)}
          size="xl"
          footer={
            <button
              type="button"
              onClick={() => setReviewResult(null)}
              className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
            >
              Close
            </button>
          }
        >
          <div className="space-y-4">
            {reviewResult.answers.map((item, idx) => {
              const isCorrect = item.selected !== null && item.selected === item.correct;
              return (
                <div key={idx} className="p-4 border border-slate-200 rounded-xl space-y-2">
                  <div className="flex items-start justify-between gap-2 text-sm font-semibold text-slate-900">
                    <span>{idx + 1}. {item.question}</span>
                    {isCorrect ? (
                      <span className="inline-flex items-center gap-1 text-xs text-emerald-700 shrink-0">
                        <CheckCircle2 size={14} /> +{item.marks}
                      </span>
                    ) : (
                      <span className="inline-flex items-center gap-1 text-xs text-rose-700 shrink-0">
                        <XCircle size={14} /> 0/{item.marks}
                      </span>
                    )}
                  </div>
                  <div className="text-xs text-slate-600 space-y-1">
                    <p>Your answer: <strong className={isCorrect ? 'text-emerald-700' : 'text-rose-700'}>{item.selected !== null ? item.options[item.selected] : 'Skipped'}</strong></p>
                    {!isCorrect && (
                      <p>Correct answer: <strong className="text-emerald-700">{item.options[item.correct]}</strong></p>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        </Modal>
      )}
      {submitTarget && setSubmissions && (
        <Modal
          title={`Submit: ${submitTarget.title}`}
          subtitle={`Due ${submitTarget.dueDate} · Max Marks: ${submitTarget.maxMarks}`}
          onClose={() => setSubmitTarget(null)}
          size="md"
          footer={
            <>
              <button
                type="button"
                onClick={() => setSubmitTarget(null)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="student-submit-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                Turn In Assignment
              </button>
            </>
          }
        >
          <form
            id="student-submit-form"
            onSubmit={(e) => {
              e.preventDefault();
              if (!subContent.trim()) return;
              const nextId = submissions.length > 0 ? Math.max(...submissions.map((s) => s.id)) + 1 : 5501;
              setSubmissions((prev) => [
                {
                  id: nextId,
                  assignmentId: submitTarget.id,
                  studentId: student.id,
                  submittedDate: today,
                  content: subContent.trim(),
                  linkUrl: subLink.trim() || undefined,
                  status: 'Submitted',
                },
                ...prev,
              ]);
              logActivity(`Submitted assignment "${submitTarget.title}"`, 'success');
              notify('Assignment submitted successfully.', 'success');
              setSubmitTarget(null);
            }}
            className="space-y-4 text-sm"
          >
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Your Answer / Notes *</label>
              <textarea
                rows={5}
                required
                value={subContent}
                onChange={(e) => setSubContent(e.target.value)}
                placeholder="Write your completed solution or summary..."
                className="w-full px-3 py-2 border border-slate-300 rounded-lg resize-none"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Project / Document Link (optional)</label>
              <input
                type="url"
                value={subLink}
                onChange={(e) => setSubLink(e.target.value)}
                placeholder="https://drive.google.com/..."
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
              />
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
};
