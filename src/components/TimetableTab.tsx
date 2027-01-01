import React, { useMemo, useState } from 'react';
import { AlertTriangle, Edit, Plus, Printer, Trash2 } from 'lucide-react';
import {
  ConfirmOptions,
  CourseItem,
  DayOfWeek,
  LogType,
  StudentBatch,
  TimetableSlot,
  UserAccount,
} from '../types';
import { hasPerm, timeRangesOverlap } from '../utils/helpers';
import { EmptyState, Modal } from './UI';

const DAYS: DayOfWeek[] = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const BATCHES: StudentBatch[] = ['Morning', 'Afternoon', 'Evening', 'Weekend'];

export const TimetableTab: React.FC<{
  timetable: TimetableSlot[];
  setTimetable: React.Dispatch<React.SetStateAction<TimetableSlot[]>>;
  courses: CourseItem[];
  currentUser: UserAccount;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({ timetable, setTimetable, courses, currentUser, logActivity, notify, confirmAction }) => {
  const canWrite = hasPerm(currentUser, 'timetableWrite');
  const [courseFilter, setCourseFilter] = useState('All');
  const [batchFilter, setBatchFilter] = useState('All');
  const [showModal, setShowModal] = useState(false);

  const [form, setForm] = useState<Omit<TimetableSlot, 'id'> & { id: number | null }>({
    id: null,
    course: courses[0]?.name || 'Computer Science',
    batch: 'Morning',
    days: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
    startTime: '09:00',
    endTime: '10:30',
    room: 'Room 101',
    instructor: '',
    topic: '',
  });

  const filtered = useMemo(
    () =>
      timetable.filter((slot) => {
        const mCourse = courseFilter === 'All' || slot.course === courseFilter;
        const mBatch = batchFilter === 'All' || slot.batch === batchFilter;
        return mCourse && mBatch;
      }),
    [timetable, courseFilter, batchFilter]
  );

  // Detect instructor or room scheduling conflicts
  const conflictWarning = useMemo(() => {
    if (!showModal || form.startTime >= form.endTime || form.days.length === 0) return null;
    for (const slot of timetable) {
      if (form.id !== null && slot.id === form.id) continue;
      const sharedDays = slot.days.filter((d) => form.days.includes(d));
      if (sharedDays.length === 0) continue;
      if (!timeRangesOverlap(form.startTime, form.endTime, slot.startTime, slot.endTime)) continue;

      if (form.room.trim() && slot.room.toLowerCase() === form.room.trim().toLowerCase()) {
        return `Room conflict: "${slot.room}" is booked by ${slot.course} (${slot.startTime}–${slot.endTime}) on ${sharedDays.join(', ')}.`;
      }
      if (form.instructor.trim() && slot.instructor.toLowerCase() === form.instructor.trim().toLowerCase()) {
        return `Instructor conflict: ${slot.instructor} is teaching ${slot.course} (${slot.startTime}–${slot.endTime}) on ${sharedDays.join(', ')}.`;
      }
    }
    return null;
  }, [showModal, form, timetable]);

  const openNew = () => {
    const defCourse = courses[0];
    setForm({
      id: null,
      course: defCourse?.name || 'Computer Science',
      batch: 'Morning',
      days: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
      startTime: '09:00',
      endTime: '10:30',
      room: 'Room 101',
      instructor: defCourse?.instructor || '',
      topic: '',
    });
    setShowModal(true);
  };

  const openEdit = (slot: TimetableSlot) => {
    setForm({ ...slot, days: [...slot.days] });
    setShowModal(true);
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (form.days.length === 0) {
      notify('Select at least one day.', 'warning');
      return;
    }
    if (form.endTime <= form.startTime) {
      notify('End time must be after start time.', 'warning');
      return;
    }
    if (form.id !== null) {
      setTimetable((prev) =>
        prev.map((s) => (s.id === form.id ? { ...form, id: form.id as number } : s))
      );
      logActivity(`Updated timetable slot for ${form.course} (${form.batch}).`, 'info');
      notify('Class slot updated.', 'success');
    } else {
      const nextId = timetable.length > 0 ? Math.max(...timetable.map((s) => s.id)) + 1 : 4001;
      setTimetable((prev) => [...prev, { ...form, id: nextId }]);
      logActivity(`Scheduled class slot: ${form.course} (${form.startTime}–${form.endTime})`, 'success');
      notify('Class slot added.', 'success');
    }
    setShowModal(false);
  };

  const handleDelete = (slot: TimetableSlot) => {
    confirmAction({
      title: 'Remove class slot?',
      message: `Delete ${slot.course} (${slot.startTime}–${slot.endTime}) in ${slot.room}?`,
      confirmLabel: 'Remove',
      danger: true,
      onConfirm: () => {
        setTimetable((prev) => prev.filter((s) => s.id !== slot.id));
        logActivity(`Deleted timetable slot for ${slot.course}`, 'warning');
        notify('Class slot removed.', 'info');
      },
    });
  };

  const toggleDay = (day: DayOfWeek) => {
    setForm((prev) => ({
      ...prev,
      days: prev.days.includes(day) ? prev.days.filter((d) => d !== day) : [...prev.days, day],
    }));
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 no-print">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Class Timetable</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Weekly schedule grid with automatic room and instructor conflict detection.
          </p>
        </div>
        <div className="flex items-center gap-2 shrink-0">
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
          >
            <Printer size={14} /> Print
          </button>
          {canWrite && (
            <button
              type="button"
              onClick={openNew}
              className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap"
            >
              <Plus size={15} /> Add Class Slot
            </button>
          )}
        </div>
      </div>

      <div className="flex flex-wrap items-center gap-3 no-print">
        <select
          value={courseFilter}
          onChange={(e) => setCourseFilter(e.target.value)}
          className="px-3 py-2 border border-slate-300 bg-white rounded-lg text-xs outline-none focus:border-navy-900"
        >
          <option value="All">All Courses</option>
          {courses.map((c) => <option key={c.id} value={c.name}>{c.name}</option>)}
        </select>
        <select
          value={batchFilter}
          onChange={(e) => setBatchFilter(e.target.value)}
          className="px-3 py-2 border border-slate-300 bg-white rounded-lg text-xs outline-none focus:border-navy-900"
        >
          <option value="All">All Batches</option>
          {BATCHES.map((b) => <option key={b} value={b}>{b}</option>)}
        </select>
      </div>

      {filtered.length === 0 ? (
        <div className="bg-white border border-slate-200 rounded-xl">
          <EmptyState
            title="No scheduled classes"
            description="Add a class slot to populate the weekly timetable."
            actionLabel={canWrite ? 'Add Class Slot' : undefined}
            onAction={canWrite ? openNew : undefined}
          />
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 print-surface">
          {DAYS.map((day) => {
            const slots = filtered
              .filter((s) => s.days.includes(day))
              .sort((a, b) => a.startTime.localeCompare(b.startTime));
            return (
              <div key={day} className="bg-white border border-slate-200 rounded-xl overflow-hidden flex flex-col">
                <div className="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                  <span className="text-sm font-bold text-slate-900">{day}</span>
                  <span className="text-xs font-mono text-slate-500">{slots.length} class{slots.length === 1 ? '' : 'es'}</span>
                </div>
                <div className="divide-y divide-slate-100 flex-1">
                  {slots.length === 0 ? (
                    <p className="p-4 text-xs text-slate-400">No classes scheduled</p>
                  ) : (
                    slots.map((slot) => (
                      <div key={`${day}-${slot.id}`} className="p-4 space-y-1.5">
                        <div className="flex items-start justify-between gap-2">
                          <span className="font-mono text-xs font-bold text-navy-900 tabular-nums">
                            {slot.startTime} – {slot.endTime}
                          </span>
                          {canWrite && (
                            <div className="inline-flex items-center gap-0.5 no-print">
                              <button type="button" onClick={() => openEdit(slot)} className="p-1 text-slate-400 hover:text-amber-700" title="Edit">
                                <Edit size={13} />
                              </button>
                              <button type="button" onClick={() => handleDelete(slot)} className="p-1 text-slate-400 hover:text-rose-700" title="Delete">
                                <Trash2 size={13} />
                              </button>
                            </div>
                          )}
                        </div>
                        <p className="text-sm font-semibold text-slate-900">{slot.course}</p>
                        <p className="text-xs text-slate-500">
                          {slot.batch} · {slot.room}{slot.instructor ? ` · ${slot.instructor}` : ''}
                        </p>
                        {slot.topic && <p className="text-xs text-slate-600">{slot.topic}</p>}
                      </div>
                    ))
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}

      {showModal && (
        <Modal
          title={form.id ? 'Edit Class Slot' : 'Add Class Slot'}
          onClose={() => setShowModal(false)}
          size="md"
          footer={
            <>
              <button type="button" onClick={() => setShowModal(false)} className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg">
                Cancel
              </button>
              <button type="submit" form="slot-form" className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg">
                Save Slot
              </button>
            </>
          }
        >
          <form id="slot-form" onSubmit={handleSave} className="space-y-4 text-sm">
            {conflictWarning && (
              <div className="bg-amber-50 border border-amber-200 text-amber-800 text-xs p-3 rounded-lg flex items-start gap-2">
                <AlertTriangle size={15} className="shrink-0 mt-0.5" />
                <span>{conflictWarning}</span>
              </div>
            )}

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Course</label>
                <select value={form.course} onChange={(e) => setForm({ ...form, course: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                  {courses.map((c) => <option key={c.id} value={c.name}>{c.name}</option>)}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Batch</label>
                <select value={form.batch} onChange={(e) => setForm({ ...form, batch: e.target.value as StudentBatch })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white">
                  {BATCHES.map((b) => <option key={b} value={b}>{b}</option>)}
                </select>
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">Days *</label>
              <div className="flex flex-wrap gap-1.5">
                {DAYS.map((day) => {
                  const active = form.days.includes(day);
                  return (
                    <button
                      key={day}
                      type="button"
                      onClick={() => toggleDay(day)}
                      className={`px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors ${
                        active ? 'bg-navy-900 text-white border-navy-900' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50'
                      }`}
                    >
                      {day}
                    </button>
                  );
                })}
              </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Start Time *</label>
                <input type="time" required value={form.startTime} onChange={(e) => setForm({ ...form, startTime: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">End Time *</label>
                <input type="time" required value={form.endTime} onChange={(e) => setForm({ ...form, endTime: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Room / Lab *</label>
                <input type="text" required value={form.room} onChange={(e) => setForm({ ...form, room: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Instructor *</label>
                <input type="text" required value={form.instructor} onChange={(e) => setForm({ ...form, instructor: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Topic / Module Note</label>
              <input type="text" value={form.topic || ''} onChange={(e) => setForm({ ...form, topic: e.target.value })} className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm" />
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
};
