import React, { useMemo } from 'react';
import { Download, Printer } from 'lucide-react';
import {
  AttendanceRecord,
  CourseItem,
  LedgerTransaction,
  LogType,
  Student,
  TestResult,
  UserAccount,
} from '../types';
import {
  calculateGrade,
  computeDenseRanks,
  downloadCSV,
  formatCurrency,
  getResultTotals,
  getStudentArrears,
  getStudentNetFee,
  hasPerm,
  todayISO,
} from '../utils/helpers';

export const ReportsTab: React.FC<{
  students: Student[];
  courses: CourseItem[];
  attendance: AttendanceRecord[];
  transactions: LedgerTransaction[];
  testResults: TestResult[];
  currentUser: UserAccount;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
}> = ({ students, courses, attendance, transactions, testResults, currentUser, logActivity, notify }) => {
  const canViewRevenue = hasPerm(currentUser, 'viewRevenue');
  const isTeacher = currentUser.role === 'teacher';

  const scopedStudents = useMemo(
    () =>
      isTeacher && currentUser.category
        ? students.filter((s) => s.category === currentUser.category)
        : students,
    [students, isTeacher, currentUser]
  );

  const courseStats = useMemo(() => {
    const list = isTeacher && currentUser.category
      ? courses.filter((c) => c.name === currentUser.category)
      : courses;

    return list.map((c) => {
      const enrolled = scopedStudents.filter((s) => s.category === c.name);
      const expected = enrolled.reduce((s, st) => s + getStudentNetFee(st), 0);
      const collected = enrolled.reduce((s, st) => s + (Number(st.paid) || 0), 0);
      const due = enrolled.reduce((s, st) => s + getStudentArrears(st), 0);
      const attRecs = attendance.filter((a) => a.course === c.name);
      const present = attRecs.filter((a) => a.status === 'Present' || a.status === 'Late').length;
      const attPct = attRecs.length > 0 ? `${((present / attRecs.length) * 100).toFixed(0)}%` : '—';
      return { name: c.name, count: enrolled.length, expected, collected, due, attPct };
    });
  }, [courses, scopedStudents, attendance, isTeacher, currentUser]);

  const exportStudents = () => {
    downloadCSV(
      `TCA_Students_${todayISO()}.csv`,
      ['Reg ID', 'Name', 'Father Name', 'Phone', 'Guardian Phone', 'CNIC', 'Gender', 'Course', 'Duration', 'Batch', 'Status', 'Total Fee', 'Discount', 'Paid', 'Arrears', 'Enroll Date'],
      scopedStudents.map((s) => [
        s.id,
        s.name,
        s.fname,
        s.phone,
        s.guardianPhone || '',
        s.cnic || '',
        s.gender,
        s.category,
        s.duration,
        s.batch || 'Morning',
        s.status,
        s.totalFee,
        s.discount,
        s.paid,
        getStudentArrears(s),
        s.enrollDate,
      ])
    );
    logActivity('Exported complete student directory CSV.', 'success');
    notify('Student directory CSV downloaded.', 'success');
  };

  const exportDefaulters = () => {
    const dueStudents = scopedStudents.filter((s) => getStudentArrears(s) > 0);
    downloadCSV(
      `TCA_Fee_Defaulters_${todayISO()}.csv`,
      ['Reg ID', 'Name', 'Father Name', 'Phone', 'Course', 'Net Fee', 'Paid', 'Balance Due'],
      dueStudents.map((s) => [
        s.id,
        s.name,
        s.fname,
        s.phone,
        s.category,
        getStudentNetFee(s),
        s.paid,
        getStudentArrears(s),
      ])
    );
    logActivity(`Exported ${dueStudents.length} fee defaulter records.`, 'info');
    notify(`Exported ${dueStudents.length} pending-fee accounts.`, 'success');
  };

  const exportLedger = () => {
    downloadCSV(
      `TCA_Financial_Ledger_${todayISO()}.csv`,
      ['Date', 'Type', 'Category', 'Description', 'Receipt Ref', 'Amount'],
      transactions.map((t) => [t.date, t.type, t.category, t.description, t.referenceReceipt || '', t.amount])
    );
    logActivity('Exported financial ledger CSV.', 'success');
    notify('Financial ledger CSV downloaded.', 'success');
  };

  const exportAttendance = () => {
    const rows = attendance.filter(
      (a) => !isTeacher || !currentUser.category || a.course === currentUser.category
    );
    downloadCSV(
      `TCA_Attendance_Report_${todayISO()}.csv`,
      ['Date', 'Reg ID', 'Student Name', 'Course', 'Status', 'Note', 'Marked By'],
      rows.map((a) => {
        const s = students.find((st) => st.id === a.studentId);
        return [a.date, a.studentId, s?.name || 'Unknown', a.course, a.status, a.note || '', a.markedBy];
      })
    );
    logActivity('Exported attendance report CSV.', 'success');
    notify('Attendance report CSV downloaded.', 'success');
  };

  const exportRankings = () => {
    const ranks = computeDenseRanks(testResults);
    downloadCSV(
      `TCA_Assessment_Rankings_${todayISO()}.csv`,
      ['Rank', 'Assessment', 'Reg ID', 'Student Name', 'MCQ Score', 'MCQ Max', 'Speech Score', 'Speech Max', 'Total', 'Max', 'Percentage', 'Grade'],
      testResults.map((r) => {
        const s = students.find((st) => st.id === r.studentId);
        const { obtained, max, percentage } = getResultTotals(r);
        return [
          ranks[r.id] || '',
          r.testTitle,
          r.studentId,
          s?.name || 'Unknown',
          r.score,
          r.total,
          r.speechMarks || 0,
          r.totalSpeechMax || 0,
          obtained,
          max,
          `${percentage.toFixed(1)}%`,
          calculateGrade(percentage).grade,
        ];
      })
    );
    logActivity('Exported assessment rankings CSV.', 'success');
    notify('Assessment rankings CSV downloaded.', 'success');
  };

  const reportCards = [
    {
      title: 'Student Directory',
      desc: `${scopedStudents.length} records including contact, course, batch, status, and fee balances.`,
      action: exportStudents,
      show: true,
    },
    {
      title: 'Fee Defaulters List',
      desc: `${scopedStudents.filter((s) => getStudentArrears(s) > 0).length} students with unpaid tuition balances.`,
      action: exportDefaulters,
      show: canViewRevenue,
    },
    {
      title: 'Income & Expenses Ledger',
      desc: `${transactions.length} transactions covering fees, rent, utilities, and operating costs.`,
      action: exportLedger,
      show: canViewRevenue,
    },
    {
      title: 'Attendance Records',
      desc: `${attendance.length} daily roll-call entries with remarks and instructors.`,
      action: exportAttendance,
      show: true,
    },
    {
      title: 'Assessment Rankings',
      desc: `${testResults.length} test & speech results with percentages and letter grades.`,
      action: exportRankings,
      show: true,
    },
  ].filter((c) => c.show);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 no-print">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Reports & Analytics</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Export spreadsheet-ready CSV reports or print a clean academy summary.
          </p>
        </div>
        <button
          type="button"
          onClick={() => window.print()}
          className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap self-start sm:self-auto"
        >
          <Printer size={14} /> Print Summary Report
        </button>
      </div>

      {/* Course Summary Table (prints cleanly!) */}
      <div className="bg-white border border-slate-200 rounded-xl overflow-hidden print-surface">
        <div className="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
          <div>
            <h3 className="text-base font-bold text-slate-900">Course Performance Summary</h3>
            <p className="text-xs text-slate-500 mt-0.5">As of {todayISO()}</p>
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm whitespace-nowrap">
            <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
              <tr>
                <th className="py-3 px-6 font-semibold">Course</th>
                <th className="py-3 px-4 font-semibold text-right">Students</th>
                <th className="py-3 px-4 font-semibold text-right">Attendance</th>
                {canViewRevenue && (
                  <>
                    <th className="py-3 px-4 font-semibold text-right">Expected Fee</th>
                    <th className="py-3 px-4 font-semibold text-right">Collected</th>
                    <th className="py-3 px-6 font-semibold text-right">Pending Due</th>
                  </>
                )}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 tabular-nums">
              {courseStats.map((c) => (
                <tr key={c.name} className="hover:bg-slate-50/70">
                  <td className="py-3 px-6 font-semibold text-slate-900">{c.name}</td>
                  <td className="py-3 px-4 text-right font-mono text-xs">{c.count}</td>
                  <td className="py-3 px-4 text-right font-mono text-xs">{c.attPct}</td>
                  {canViewRevenue && (
                    <>
                      <td className="py-3 px-4 text-right font-mono text-xs text-slate-700">{formatCurrency(c.expected)}</td>
                      <td className="py-3 px-4 text-right font-mono text-xs font-semibold text-emerald-700">{formatCurrency(c.collected)}</td>
                      <td className="py-3 px-6 text-right font-mono text-xs font-bold text-rose-700">{formatCurrency(c.due)}</td>
                    </>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Export Grid */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 no-print">
        {reportCards.map((card) => (
          <div key={card.title} className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col justify-between gap-4">
            <div>
              <h3 className="text-sm font-bold text-slate-900">{card.title}</h3>
              <p className="text-xs text-slate-500 mt-1 leading-relaxed">{card.desc}</p>
            </div>
            <button
              type="button"
              onClick={card.action}
              className="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-navy-900 bg-slate-50 border border-slate-200 rounded-lg hover:bg-slate-100 transition-colors"
            >
              <Download size={14} /> Download CSV
            </button>
          </div>
        ))}
      </div>
    </div>
  );
};
