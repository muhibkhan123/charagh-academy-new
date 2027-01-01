import React, { useMemo, useState } from 'react';
import { Download } from 'lucide-react';
import {
  AttendanceRecord,
  AttendanceStatus,
  CourseItem,
  LogType,
  Student,
  UserAccount,
} from '../types';
import { downloadCSV, hasPerm, todayISO } from '../utils/helpers';
import { EmptyState } from './UI';

const STATUS_OPTIONS: AttendanceStatus[] = ['Present', 'Absent', 'Late', 'Leave'];

export const AttendanceTab: React.FC<{
  students: Student[];
  courses: CourseItem[];
  attendance: AttendanceRecord[];
  setAttendance: React.Dispatch<React.SetStateAction<AttendanceRecord[]>>;
  currentUser: UserAccount;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
}> = ({ students, courses, attendance, setAttendance, currentUser, logActivity, notify }) => {
  const canWrite = hasPerm(currentUser, 'attendanceWrite');
  const isTeacher = currentUser.role === 'teacher';

  const [subTab, setSubTab] = useState<'daily' | 'summary'>('daily');
  const [selectedDate, setSelectedDate] = useState(todayISO());
  const [selectedCourse, setSelectedCourse] = useState(
    isTeacher && currentUser.category ? currentUser.category : 'All'
  );

  const visibleStudents = useMemo(
    () =>
      students.filter((s) => {
        if (s.status !== 'Active') return false;
        if (isTeacher && currentUser.category && s.category !== currentUser.category) return false;
        if (selectedCourse !== 'All' && s.category !== selectedCourse) return false;
        return true;
      }),
    [students, selectedCourse, isTeacher, currentUser]
  );

  const recordMap = useMemo(() => {
    const map = new Map<string, AttendanceRecord>();
    attendance.forEach((rec) => map.set(rec.id, rec));
    return map;
  }, [attendance]);

  const setStudentAttendance = (student: Student, status: AttendanceStatus, note?: string) => {
    if (!canWrite) return;
    const id = `${selectedDate}_${student.id}`;
    const existing = recordMap.get(id);
    const updated: AttendanceRecord = {
      id,
      date: selectedDate,
      studentId: student.id,
      course: student.category,
      status,
      note: note !== undefined ? note : existing?.note || '',
      markedBy: currentUser.name,
    };

    setAttendance((prev) => {
      const idx = prev.findIndex((r) => r.id === id);
      if (idx >= 0) {
        const clone = [...prev];
        clone[idx] = updated;
        return clone;
      }
      return [updated, ...prev];
    });
  };

  const markAll = (status: AttendanceStatus) => {
    if (!canWrite || visibleStudents.length === 0) return;
    setAttendance((prev) => {
      const nextMap = new Map(prev.map((r) => [r.id, r]));
      visibleStudents.forEach((s) => {
        const id = `${selectedDate}_${s.id}`;
        const existing = nextMap.get(id);
        nextMap.set(id, {
          id,
          date: selectedDate,
          studentId: s.id,
          course: s.category,
          status,
          note: existing?.note || '',
          markedBy: currentUser.name,
        });
      });
      return Array.from(nextMap.values());
    });
    logActivity(`Marked ${visibleStudents.length} students as ${status} for ${selectedDate}.`, 'info');
    notify(`Marked all ${visibleStudents.length} students as ${status}.`, 'success');
  };

  const dailyCounts = useMemo(() => {
    let present = 0;
    let absent = 0;
    let late = 0;
    let leave = 0;
    let unmarked = 0;

    visibleStudents.forEach((s) => {
      const rec = recordMap.get(`${selectedDate}_${s.id}`);
      if (!rec) unmarked++;
      else if (rec.status === 'Present') present++;
      else if (rec.status === 'Absent') absent++;
      else if (rec.status === 'Late') late++;
      else leave++;
    });

    return { present, absent, late, leave, unmarked };
  }, [visibleStudents, recordMap, selectedDate]);

  const summaryRows = useMemo(() => {
    return visibleStudents.map((s) => {
      const recs = attendance.filter((r) => r.studentId === s.id);
      const present = recs.filter((r) => r.status === 'Present').length;
      const late = recs.filter((r) => r.status === 'Late').length;
      const absent = recs.filter((r) => r.status === 'Absent').length;
      const leave = recs.filter((r) => r.status === 'Leave').length;
      const total = recs.length;
      const pct = total > 0 ? ((present + late) / total) * 100 : null;
      return { student: s, present, late, absent, leave, total, pct };
    });
  }, [visibleStudents, attendance]);

  const exportAttendanceCsv = () => {
    const filtered = attendance.filter((r) => {
      if (isTeacher && currentUser.category && r.course !== currentUser.category) return false;
      if (selectedCourse !== 'All' && r.course !== selectedCourse) return false;
      return true;
    });
    downloadCSV(
      `TCA_Attendance_${selectedDate}.csv`,
      ['Date', 'Reg ID', 'Student Name', 'Course', 'Status', 'Note', 'Marked By'],
      filtered.map((r) => {
        const s = students.find((st) => st.id === r.studentId);
        return [r.date, r.studentId, s?.name || 'Unknown', r.course, r.status, r.note || '', r.markedBy];
      })
    );
    logActivity('Exported attendance records to CSV.', 'info');
    notify('Attendance CSV downloaded.', 'success');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Attendance Register</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Mark daily roll call, track attendance percentages, and flag students below 75%.
          </p>
        </div>
        <button
          type="button"
          onClick={exportAttendanceCsv}
          className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 whitespace-nowrap shrink-0 self-start sm:self-auto"
        >
          <Download size={14} /> Export CSV
        </button>
      </div>

      {/* Tabs + Controls */}
      <div className="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-200 pb-3">
        <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-lg self-start">
          <button
            type="button"
            onClick={() => setSubTab('daily')}
            className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
              subTab === 'daily' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Daily Roll Call
          </button>
          <button
            type="button"
            onClick={() => setSubTab('summary')}
            className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
              subTab === 'summary' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Percentage Summary
          </button>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {subTab === 'daily' && (
            <input
              type="date"
              value={selectedDate}
              onChange={(e) => setSelectedDate(e.target.value)}
              className="px-3 py-1.5 border border-slate-300 bg-white rounded-lg text-xs font-mono outline-none focus:border-navy-900"
            />
          )}
          {!isTeacher && (
            <select
              value={selectedCourse}
              onChange={(e) => setSelectedCourse(e.target.value)}
              className="px-3 py-1.5 border border-slate-300 bg-white rounded-lg text-xs outline-none focus:border-navy-900"
            >
              <option value="All">All Courses</option>
              {courses.map((c) => (
                <option key={c.id} value={c.name}>{c.name}</option>
              ))}
            </select>
          )}
        </div>
      </div>

      {subTab === 'daily' ? (
        <div className="space-y-4">
          <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-4">
            <div className="flex flex-wrap items-center gap-4 text-xs tabular-nums">
              <span className="text-slate-600">Present: <strong className="font-mono text-emerald-700">{dailyCounts.present}</strong></span>
              <span className="text-slate-600">Late: <strong className="font-mono text-amber-700">{dailyCounts.late}</strong></span>
              <span className="text-slate-600">Absent: <strong className="font-mono text-rose-700">{dailyCounts.absent}</strong></span>
              <span className="text-slate-600">Leave: <strong className="font-mono text-navy-700">{dailyCounts.leave}</strong></span>
              <span className="text-slate-600">Unmarked: <strong className="font-mono text-slate-900">{dailyCounts.unmarked}</strong></span>
            </div>

            {canWrite && visibleStudents.length > 0 && (
              <div className="flex items-center gap-2">
                <button
                  type="button"
                  onClick={() => markAll('Present')}
                  className="px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg hover:bg-emerald-100 whitespace-nowrap"
                >
                  Mark All Present
                </button>
                <button
                  type="button"
                  onClick={() => markAll('Absent')}
                  className="px-3 py-1.5 text-xs font-semibold text-rose-800 bg-rose-50 border border-rose-200 rounded-lg hover:bg-rose-100 whitespace-nowrap"
                >
                  Mark All Absent
                </button>
              </div>
            )}
          </div>

          <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
            {visibleStudents.length === 0 ? (
              <EmptyState
                title="No active students found"
                description="Enroll active students in this course to mark daily attendance."
              />
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm whitespace-nowrap">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                    <tr>
                      <th className="py-3 px-5 font-semibold">Student</th>
                      <th className="py-3 px-4 font-semibold">Course</th>
                      <th className="py-3 px-4 font-semibold">Status ({selectedDate})</th>
                      <th className="py-3 px-5 font-semibold">Remarks</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {visibleStudents.map((s) => {
                      const rec = recordMap.get(`${selectedDate}_${s.id}`);
                      return (
                        <tr key={s.id} className="hover:bg-slate-50/70 transition-colors">
                          <td className="py-3 px-5">
                            <div className="font-semibold text-slate-900">{s.name}</div>
                            <div className="text-xs font-mono text-slate-500">#{s.id} · {s.batch || 'Morning'}</div>
                          </td>
                          <td className="py-3 px-4 text-xs text-slate-600">{s.category}</td>
                          <td className="py-3 px-4">
                            <div className="inline-flex items-center gap-1 p-1 bg-slate-100 rounded-lg">
                              {STATUS_OPTIONS.map((opt) => {
                                const active = rec?.status === opt;
                                const activeStyle =
                                  opt === 'Present'
                                    ? 'bg-emerald-600 text-white'
                                    : opt === 'Absent'
                                      ? 'bg-rose-600 text-white'
                                      : opt === 'Late'
                                        ? 'bg-amber-500 text-white'
                                        : 'bg-navy-800 text-white';
                                return (
                                  <button
                                    key={opt}
                                    type="button"
                                    disabled={!canWrite}
                                    onClick={() => setStudentAttendance(s, opt)}
                                    className={`px-2.5 py-1 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
                                      active ? activeStyle : 'text-slate-600 hover:bg-white'
                                    }`}
                                  >
                                    {opt}
                                  </button>
                                );
                              })}
                            </div>
                          </td>
                          <td className="py-3 px-5 min-w-[200px]">
                            <input
                              type="text"
                              disabled={!canWrite}
                              value={rec?.note || ''}
                              placeholder={rec ? 'Add note...' : 'Mark status first'}
                              onChange={(e) => {
                                if (!rec) return;
                                setStudentAttendance(s, rec.status, e.target.value);
                              }}
                              className="w-full px-2.5 py-1 text-xs border border-slate-200 rounded-md outline-none focus:border-navy-900 disabled:bg-slate-50"
                            />
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </div>
      ) : (
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {summaryRows.length === 0 ? (
            <EmptyState title="No students to summarize" description="Select a course with active students." />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Student</th>
                    <th className="py-3 px-4 font-semibold">Course</th>
                    <th className="py-3 px-4 font-semibold text-right">Present</th>
                    <th className="py-3 px-4 font-semibold text-right">Late</th>
                    <th className="py-3 px-4 font-semibold text-right">Absent</th>
                    <th className="py-3 px-4 font-semibold text-right">Leave</th>
                    <th className="py-3 px-5 font-semibold text-right">Attendance %</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {summaryRows.map(({ student, present, late, absent, leave, total, pct }) => (
                    <tr key={student.id} className="hover:bg-slate-50/70">
                      <td className="py-3 px-5">
                        <div className="font-semibold text-slate-900">{student.name}</div>
                        <div className="text-xs font-mono text-slate-500">#{student.id}</div>
                      </td>
                      <td className="py-3 px-4 text-xs text-slate-600">{student.category}</td>
                      <td className="py-3 px-4 text-right font-mono text-xs text-emerald-700">{present}</td>
                      <td className="py-3 px-4 text-right font-mono text-xs text-amber-700">{late}</td>
                      <td className="py-3 px-4 text-right font-mono text-xs text-rose-700">{absent}</td>
                      <td className="py-3 px-4 text-right font-mono text-xs text-slate-600">{leave}</td>
                      <td className="py-3 px-5 text-right font-mono text-xs">
                        {pct === null ? (
                          <span className="text-slate-400">No data</span>
                        ) : (
                          <span className={`font-bold ${pct < 75 ? 'text-rose-700' : 'text-emerald-700'}`}>
                            {pct.toFixed(1)}% ({present + late}/{total})
                          </span>
                        )}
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
  );
};
