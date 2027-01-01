import React, { useMemo } from 'react';
import { ArrowRight } from 'lucide-react';
import {
  AttendanceRecord,
  CourseItem,
  LedgerTransaction,
  Student,
  TabId,
  TestResult,
  UserAccount,
} from '../types';
import {
  formatCurrency,
  getStudentArrears,
  getStudentNetFee,
  hasPerm,
  todayISO,
} from '../utils/helpers';
import { EmptyState, StatCard } from './UI';

export const DashboardTab: React.FC<{
  students: Student[];
  courses: CourseItem[];
  transactions: LedgerTransaction[];
  attendance: AttendanceRecord[];
  testResults: TestResult[];
  currentUser: UserAccount;
  onNavigate: (tab: TabId) => void;
}> = ({ students, courses, transactions, attendance, testResults, currentUser, onNavigate }) => {
  const canViewRevenue = hasPerm(currentUser, 'viewRevenue');
  const canReadFees = hasPerm(currentUser, 'feesRead');
  const canReadAttendance = hasPerm(currentUser, 'attendanceRead');

  const scopedStudents = useMemo(
    () =>
      currentUser.role === 'teacher' && currentUser.category
        ? students.filter((s) => s.category === currentUser.category)
        : students,
    [students, currentUser]
  );

  const metrics = useMemo(() => {
    const activeCount = scopedStudents.filter((s) => s.status === 'Active').length;
    let expected = 0;
    let collected = 0;
    let arrears = 0;

    scopedStudents.forEach((s) => {
      const net = getStudentNetFee(s);
      expected += net;
      collected += Number(s.paid) || 0;
      arrears += getStudentArrears(s);
    });

    const collectionRate = expected > 0 ? Math.min(100, (collected / expected) * 100) : 0;

    const today = todayISO();
    const todayRecords = attendance.filter(
      (a) =>
        a.date === today &&
        (currentUser.role !== 'teacher' || !currentUser.category || a.course === currentUser.category)
    );
    const presentToday = todayRecords.filter((a) => a.status === 'Present' || a.status === 'Late').length;
    const attendanceRate = todayRecords.length > 0 ? (presentToday / todayRecords.length) * 100 : null;

    return {
      total: scopedStudents.length,
      activeCount,
      expected,
      collected,
      arrears,
      collectionRate,
      todayMarked: todayRecords.length,
      presentToday,
      attendanceRate,
    };
  }, [scopedStudents, attendance, currentUser]);

  const monthlyData = useMemo(() => {
    const map = new Map<string, { label: string; income: number; expense: number }>();
    const now = new Date();
    for (let i = 5; i >= 0; i--) {
      const d = new Date(now.getFullYear(), now.getMonth() - i, 1);
      const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
      const label = d.toLocaleString('en-US', { month: 'short' });
      map.set(key, { label, income: 0, expense: 0 });
    }

    transactions.forEach((tx) => {
      const key = tx.date.slice(0, 7);
      const entry = map.get(key);
      if (entry) {
        if (tx.type === 'income') entry.income += Number(tx.amount) || 0;
        else entry.expense += Number(tx.amount) || 0;
      }
    });

    return Array.from(map.values());
  }, [transactions]);

  const maxMonthlyVal = Math.max(
    1,
    ...monthlyData.flatMap((m) => [m.income, m.expense])
  );

  const courseBreakdown = useMemo(() => {
    const visibleCourses =
      currentUser.role === 'teacher' && currentUser.category
        ? courses.filter((c) => c.name === currentUser.category)
        : courses;

    return visibleCourses.map((c) => {
      const enrolled = scopedStudents.filter((s) => s.category === c.name);
      const totalCollected = enrolled.reduce((sum, s) => sum + (Number(s.paid) || 0), 0);
      const totalDue = enrolled.reduce((sum, s) => sum + getStudentArrears(s), 0);
      return {
        name: c.name,
        count: enrolled.length,
        collected: totalCollected,
        due: totalDue,
      };
    });
  }, [courses, scopedStudents, currentUser]);

  const defaulters = useMemo(
    () =>
      scopedStudents
        .map((s) => ({ student: s, arrears: getStudentArrears(s) }))
        .filter((x) => x.arrears > 0)
        .sort((a, b) => b.arrears - a.arrears)
        .slice(0, 5),
    [scopedStudents]
  );

  const recentEnrollments = useMemo(
    () => [...scopedStudents].sort((a, b) => b.id - a.id).slice(0, 5),
    [scopedStudents]
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Overview Dashboard</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Key enrollment, attendance, and financial metrics across{' '}
            {currentUser.role === 'teacher' ? currentUser.category : 'all academy courses'}.
          </p>
        </div>
        <div className="text-xs text-slate-500 tabular-nums">
          {todayISO()} · {testResults.length} recorded assessments
        </div>
      </div>

      {/* KPI Strip */}
      <div className={`grid grid-cols-1 sm:grid-cols-2 ${canViewRevenue ? 'lg:grid-cols-4' : 'lg:grid-cols-2'} gap-4`}>
        <StatCard
          label="Total Enrollment"
          value={String(metrics.total)}
          detail={`${metrics.activeCount} active students`}
        />

        {canReadAttendance && (
          <StatCard
            label="Today's Attendance"
            value={metrics.attendanceRate !== null ? `${metrics.attendanceRate.toFixed(0)}%` : 'Unmarked'}
            detail={
              metrics.todayMarked > 0
                ? `${metrics.presentToday} of ${metrics.todayMarked} marked present or late`
                : 'No attendance marked today'
            }
            tone={
              metrics.attendanceRate === null
                ? 'default'
                : metrics.attendanceRate >= 80
                  ? 'positive'
                  : 'warning'
            }
            progress={metrics.attendanceRate ?? 0}
          />
        )}

        {canViewRevenue && (
          <>
            <StatCard
              label="Fee Revenue Collected"
              value={formatCurrency(metrics.collected)}
              detail={`${metrics.collectionRate.toFixed(1)}% of ${formatCurrency(metrics.expected)}`}
              tone="positive"
              progress={metrics.collectionRate}
            />
            <StatCard
              label="Outstanding Arrears"
              value={formatCurrency(metrics.arrears)}
              detail={`${defaulters.length} account${defaulters.length === 1 ? '' : 's'} with pending dues`}
              tone={metrics.arrears > 0 ? 'danger' : 'positive'}
            />
          </>
        )}
      </div>

      {/* Cashflow Chart & Course Breakdown */}
      <div className={`grid grid-cols-1 ${canViewRevenue ? 'lg:grid-cols-12' : ''} gap-6`}>
        {canViewRevenue && (
          <div className="lg:col-span-7 bg-white border border-slate-200 rounded-xl p-6">
            <div className="flex items-center justify-between gap-4 mb-5">
              <div>
                <h3 className="text-base font-bold text-slate-900">Income vs. Expenses</h3>
                <p className="text-xs text-slate-500 mt-0.5">Last 6 months from ledger transactions</p>
              </div>
              <div className="flex items-center gap-4 text-xs text-slate-600 shrink-0">
                <span className="inline-flex items-center gap-1.5">
                  <span className="h-2.5 w-2.5 rounded-sm bg-navy-900" /> Income
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <span className="h-2.5 w-2.5 rounded-sm bg-amber-500" /> Expense
                </span>
              </div>
            </div>

            <div className="w-full overflow-x-auto">
              <svg viewBox="0 0 540 210" className="w-full h-52 min-w-[380px]" role="img" aria-label="Monthly Income vs Expenses chart">
                {[0, 0.25, 0.5, 0.75, 1].map((frac, idx) => {
                  const y = 172 - frac * 140;
                  return (
                    <g key={idx}>
                      <line x1="56" y1={y} x2="528" y2={y} stroke="#e2e8f0" strokeWidth="1" strokeDasharray={frac === 0 ? undefined : '3 3'} />
                      <text x="50" y={y + 4} textAnchor="end" fontSize="10" fill="#64748b" fontFamily="JetBrains Mono, monospace">
                        {Math.round((maxMonthlyVal * frac) / 1000)}k
                      </text>
                    </g>
                  );
                })}
                {monthlyData.map((m, i) => {
                  const gx = 74 + i * 76;
                  const incH = (m.income / maxMonthlyVal) * 140;
                  const expH = (m.expense / maxMonthlyVal) * 140;
                  return (
                    <g key={m.label}>
                      <rect
                        x={gx}
                        y={172 - incH}
                        width="22"
                        height={Math.max(2, incH)}
                        rx="3"
                        fill="#0b3b60"
                      >
                        <title>{`${m.label} Income: ${formatCurrency(m.income)}`}</title>
                      </rect>
                      <rect
                        x={gx + 26}
                        y={172 - expH}
                        width="22"
                        height={Math.max(2, expH)}
                        rx="3"
                        fill="#d97706"
                      >
                        <title>{`${m.label} Expense: ${formatCurrency(m.expense)}`}</title>
                      </rect>
                      <text
                        x={gx + 24}
                        y="194"
                        textAnchor="middle"
                        fontSize="11"
                        fill="#475569"
                        fontFamily="Plus Jakarta Sans, sans-serif"
                      >
                        {m.label}
                      </text>
                    </g>
                  );
                })}
              </svg>
            </div>
          </div>
        )}

        <div className={`${canViewRevenue ? 'lg:col-span-5' : ''} bg-white border border-slate-200 rounded-xl p-6`}>
          <div className="flex items-center justify-between mb-4">
            <h3 className="text-base font-bold text-slate-900">Enrollment by Course</h3>
            <button
              type="button"
              onClick={() => onNavigate('students')}
              className="text-xs font-semibold text-navy-900 hover:underline inline-flex items-center gap-1 whitespace-nowrap"
            >
              View Directory <ArrowRight size={13} />
            </button>
          </div>
          <div className="space-y-4">
            {courseBreakdown.map((c) => {
              const pct = metrics.total > 0 ? (c.count / metrics.total) * 100 : 0;
              return (
                <div key={c.name}>
                  <div className="flex items-baseline justify-between gap-2 text-sm">
                    <span className="font-medium text-slate-800 truncate">{c.name}</span>
                    <span className="text-xs font-mono text-slate-500 tabular-nums shrink-0">
                      {c.count} student{c.count === 1 ? '' : 's'}
                    </span>
                  </div>
                  <div className="w-full h-1.5 bg-slate-100 rounded-full mt-1.5 overflow-hidden">
                    <div className="h-full bg-navy-800 rounded-full" style={{ width: `${pct}%` }} />
                  </div>
                  {canViewRevenue && (
                    <p className="text-[11px] text-slate-500 mt-1 tabular-nums">
                      Collected {formatCurrency(c.collected)} · Pending {formatCurrency(c.due)}
                    </p>
                  )}
                </div>
              );
            })}
          </div>
        </div>
      </div>

      {/* Bottom Tables */}
      <div className={`grid grid-cols-1 ${canReadFees ? 'lg:grid-cols-2' : ''} gap-6`}>
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div className="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 className="text-base font-bold text-slate-900">Recent Enrollments</h3>
            <button
              type="button"
              onClick={() => onNavigate('students')}
              className="text-xs font-semibold text-navy-900 hover:underline"
            >
              Manage
            </button>
          </div>
          {recentEnrollments.length === 0 ? (
            <EmptyState
              title="No students enrolled yet"
              description="Add your first student to begin tracking attendance, fees, and assessments."
              actionLabel="Add Student"
              onAction={() => onNavigate('students')}
            />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-2.5 px-5 font-semibold">ID</th>
                    <th className="py-2.5 px-4 font-semibold">Student</th>
                    <th className="py-2.5 px-4 font-semibold">Course</th>
                    <th className="py-2.5 px-5 font-semibold text-right">Enrolled</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {recentEnrollments.map((s) => (
                    <tr key={s.id} className="hover:bg-slate-50/70 transition-colors">
                      <td className="py-3 px-5 font-mono text-xs text-slate-500">#{s.id}</td>
                      <td className="py-3 px-4 font-semibold text-slate-900">{s.name}</td>
                      <td className="py-3 px-4 text-xs text-slate-600">{s.category}</td>
                      <td className="py-3 px-5 text-right font-mono text-xs text-slate-500">{s.enrollDate}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        {canReadFees && (
          <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
              <h3 className="text-base font-bold text-slate-900">Pending Fee Balances</h3>
              <button
                type="button"
                onClick={() => onNavigate('fees')}
                className="text-xs font-semibold text-navy-900 hover:underline"
              >
                Collect Fees
              </button>
            </div>
            {defaulters.length === 0 ? (
              <EmptyState
                title="All fees cleared"
                description="Every enrolled student account currently has zero outstanding balance."
              />
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                    <tr>
                      <th className="py-2.5 px-5 font-semibold">Student</th>
                      <th className="py-2.5 px-4 font-semibold">Course</th>
                      <th className="py-2.5 px-5 font-semibold text-right">Due</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 tabular-nums">
                    {defaulters.map(({ student, arrears }) => (
                      <tr key={student.id} className="hover:bg-slate-50/70 transition-colors">
                        <td className="py-3 px-5">
                          <div className="font-semibold text-slate-900">{student.name}</div>
                          <div className="text-xs font-mono text-slate-500">#{student.id}</div>
                        </td>
                        <td className="py-3 px-4 text-xs text-slate-600">{student.category}</td>
                        <td className="py-3 px-5 text-right font-mono text-xs font-bold text-rose-700">
                          {formatCurrency(arrears)}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
};
