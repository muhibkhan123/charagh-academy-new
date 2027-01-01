import React, { useMemo, useState } from 'react';
import {
  BookOpen,
  CheckCircle2,
  Edit,
  ExternalLink,
  FileText,
  Plus,
  Search,
  Trash2,
} from 'lucide-react';
import {
  AssignmentItem,
  AssignmentSubmission,
  ConfirmOptions,
  CourseItem,
  LogType,
  MaterialType,
  Student,
  StudyMaterial,
  UserAccount,
} from '../types';
import { hasPerm, todayISO } from '../utils/helpers';
import { EmptyState, Modal, StatCard } from './UI';

const MATERIAL_TYPES: MaterialType[] = ['Notes', 'Slides', 'Video', 'Worksheet', 'Link'];

export const AssignmentsTab: React.FC<{
  assignments: AssignmentItem[];
  setAssignments: React.Dispatch<React.SetStateAction<AssignmentItem[]>>;
  submissions: AssignmentSubmission[];
  setSubmissions: React.Dispatch<React.SetStateAction<AssignmentSubmission[]>>;
  studyMaterials: StudyMaterial[];
  setStudyMaterials: React.Dispatch<React.SetStateAction<StudyMaterial[]>>;
  courses: CourseItem[];
  students: Student[];
  currentUser: UserAccount;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  assignments,
  setAssignments,
  submissions,
  setSubmissions,
  studyMaterials,
  setStudyMaterials,
  courses,
  students,
  currentUser,
  logActivity,
  notify,
  confirmAction,
}) => {
  const isTeacher = currentUser.role === 'teacher';
  const canWrite = hasPerm(currentUser, 'assignmentsWrite');
  const today = todayISO();

  const availableCourses = useMemo(
    () =>
      isTeacher && currentUser.category
        ? courses.filter((c) => c.name === currentUser.category)
        : courses,
    [courses, isTeacher, currentUser.category]
  );

  const [subTab, setSubTab] = useState<'assignments' | 'materials'>('assignments');
  const [courseFilter, setCourseFilter] = useState<string>(
    isTeacher && currentUser.category ? currentUser.category : 'All'
  );
  const [search, setSearch] = useState('');

  // Assignment CRUD Modal
  const [showAssignmentModal, setShowAssignmentModal] = useState(false);
  const [aForm, setAForm] = useState({
    id: null as number | null,
    title: '',
    course: availableCourses[0]?.name || courses[0]?.name || 'Computer Science',
    dueDate: today,
    maxMarks: 20,
    instructions: '',
    attachmentUrl: '',
  });

  // Submissions Review & Grading Modal
  const [reviewAssignment, setReviewAssignment] = useState<AssignmentItem | null>(null);
  const [gradingDrafts, setGradingDrafts] = useState<Record<number, { marks: string; feedback: string }>>({});

  // Study Material CRUD Modal
  const [showMaterialModal, setShowMaterialModal] = useState(false);
  const [mForm, setMForm] = useState({
    id: null as number | null,
    title: '',
    course: availableCourses[0]?.name || courses[0]?.name || 'Computer Science',
    type: 'Notes' as MaterialType,
    description: '',
    url: '',
  });

  const scopedAssignments = useMemo(() => {
    const term = search.trim().toLowerCase();
    return assignments
      .filter((a) => {
        if (isTeacher && currentUser.category && a.course !== currentUser.category) return false;
        if (courseFilter !== 'All' && a.course !== courseFilter) return false;
        if (term && !a.title.toLowerCase().includes(term) && !a.course.toLowerCase().includes(term)) {
          return false;
        }
        return true;
      })
      .sort((a, b) => b.dueDate.localeCompare(a.dueDate));
  }, [assignments, isTeacher, currentUser.category, courseFilter, search]);

  const scopedMaterials = useMemo(() => {
    const term = search.trim().toLowerCase();
    return studyMaterials
      .filter((m) => {
        if (isTeacher && currentUser.category && m.course !== currentUser.category) return false;
        if (courseFilter !== 'All' && m.course !== courseFilter) return false;
        if (
          term &&
          !m.title.toLowerCase().includes(term) &&
          !m.description.toLowerCase().includes(term) &&
          !m.type.toLowerCase().includes(term)
        ) {
          return false;
        }
        return true;
      })
      .sort((a, b) => b.date.localeCompare(a.date));
  }, [studyMaterials, isTeacher, currentUser.category, courseFilter, search]);

  const stats = useMemo(() => {
    const activeAssignments = scopedAssignments.filter((a) => a.dueDate >= today).length;
    const pendingGrading = submissions.filter(
      (s) =>
        s.status === 'Submitted' &&
        scopedAssignments.some((a) => a.id === s.assignmentId)
    ).length;
    return {
      totalAssignments: scopedAssignments.length,
      activeAssignments,
      pendingGrading,
      totalMaterials: scopedMaterials.length,
    };
  }, [scopedAssignments, scopedMaterials, submissions, today]);

  const openNewAssignment = () => {
    setAForm({
      id: null,
      title: '',
      course: availableCourses[0]?.name || courses[0]?.name || 'Computer Science',
      dueDate: today,
      maxMarks: 20,
      instructions: '',
      attachmentUrl: '',
    });
    setShowAssignmentModal(true);
  };

  const openEditAssignment = (a: AssignmentItem) => {
    setAForm({
      id: a.id,
      title: a.title,
      course: a.course,
      dueDate: a.dueDate,
      maxMarks: a.maxMarks,
      instructions: a.instructions,
      attachmentUrl: a.attachmentUrl || '',
    });
    setShowAssignmentModal(true);
  };

  const handleSaveAssignment = (e: React.FormEvent) => {
    e.preventDefault();
    if (!aForm.title.trim()) return;
    if (aForm.id !== null) {
      setAssignments((prev) =>
        prev.map((a) =>
          a.id === aForm.id
            ? {
                ...a,
                title: aForm.title.trim(),
                course: aForm.course,
                dueDate: aForm.dueDate,
                maxMarks: Math.max(1, Number(aForm.maxMarks) || 20),
                instructions: aForm.instructions.trim(),
                attachmentUrl: aForm.attachmentUrl.trim() || undefined,
              }
            : a
        )
      );
      logActivity(`Updated assignment: ${aForm.title.trim()}`, 'info');
      notify('Assignment updated.', 'success');
    } else {
      const nextId = assignments.length > 0 ? Math.max(...assignments.map((a) => a.id)) + 1 : 5001;
      setAssignments((prev) => [
        {
          id: nextId,
          title: aForm.title.trim(),
          course: aForm.course,
          dueDate: aForm.dueDate,
          maxMarks: Math.max(1, Number(aForm.maxMarks) || 20),
          instructions: aForm.instructions.trim(),
          attachmentUrl: aForm.attachmentUrl.trim() || undefined,
          createdBy: currentUser.name,
          createdDate: today,
        },
        ...prev,
      ]);
      logActivity(`Posted assignment: ${aForm.title.trim()} (${aForm.course})`, 'success');
      notify('Assignment posted.', 'success');
    }
    setShowAssignmentModal(false);
  };

  const handleDeleteAssignment = (a: AssignmentItem) => {
    confirmAction({
      title: 'Delete assignment?',
      message: `Remove "${a.title}" and all associated student submissions?`,
      confirmLabel: 'Delete',
      danger: true,
      onConfirm: () => {
        setAssignments((prev) => prev.filter((item) => item.id !== a.id));
        setSubmissions((prev) => prev.filter((sub) => sub.assignmentId !== a.id));
        logActivity(`Deleted assignment: ${a.title}`, 'warning');
        notify('Assignment removed.', 'info');
      },
    });
  };

  const openSubmissionsReview = (a: AssignmentItem) => {
    const drafts: Record<number, { marks: string; feedback: string }> = {};
    submissions
      .filter((s) => s.assignmentId === a.id)
      .forEach((s) => {
        drafts[s.id] = {
          marks: s.marks !== undefined ? String(s.marks) : '',
          feedback: s.feedback || '',
        };
      });
    setGradingDrafts(drafts);
    setReviewAssignment(a);
  };

  const handleGradeSubmission = (sub: AssignmentSubmission, maxMarks: number) => {
    const draft = gradingDrafts[sub.id];
    const marksNum = Math.min(maxMarks, Math.max(0, Number(draft?.marks) || 0));
    setSubmissions((prev) =>
      prev.map((s) =>
        s.id === sub.id
          ? {
              ...s,
              marks: marksNum,
              feedback: draft?.feedback?.trim() || '',
              gradedBy: currentUser.name,
              status: 'Graded',
            }
          : s
      )
    );
    logActivity(`Graded submission #${sub.id} (${marksNum}/${maxMarks})`, 'success');
    notify('Submission graded.', 'success');
  };

  const openNewMaterial = () => {
    setMForm({
      id: null,
      title: '',
      course: availableCourses[0]?.name || courses[0]?.name || 'Computer Science',
      type: 'Notes',
      description: '',
      url: '',
    });
    setShowMaterialModal(true);
  };

  const openEditMaterial = (m: StudyMaterial) => {
    setMForm({
      id: m.id,
      title: m.title,
      course: m.course,
      type: m.type,
      description: m.description,
      url: m.url || '',
    });
    setShowMaterialModal(true);
  };

  const handleSaveMaterial = (e: React.FormEvent) => {
    e.preventDefault();
    if (!mForm.title.trim()) return;
    if (mForm.id !== null) {
      setStudyMaterials((prev) =>
        prev.map((m) =>
          m.id === mForm.id
            ? {
                ...m,
                title: mForm.title.trim(),
                course: mForm.course,
                type: mForm.type,
                description: mForm.description.trim(),
                url: mForm.url.trim() || undefined,
              }
            : m
        )
      );
      logActivity(`Updated study material: ${mForm.title.trim()}`, 'info');
      notify('Study material updated.', 'success');
    } else {
      const nextId = studyMaterials.length > 0 ? Math.max(...studyMaterials.map((m) => m.id)) + 1 : 6001;
      setStudyMaterials((prev) => [
        {
          id: nextId,
          title: mForm.title.trim(),
          course: mForm.course,
          type: mForm.type,
          description: mForm.description.trim(),
          url: mForm.url.trim() || undefined,
          uploadedBy: currentUser.name,
          date: today,
        },
        ...prev,
      ]);
      logActivity(`Shared study material: ${mForm.title.trim()} (${mForm.course})`, 'success');
      notify('Study material published.', 'success');
    }
    setShowMaterialModal(false);
  };

  const handleDeleteMaterial = (m: StudyMaterial) => {
    confirmAction({
      title: 'Delete study material?',
      message: `Remove "${m.title}" from the course library?`,
      confirmLabel: 'Delete',
      danger: true,
      onConfirm: () => {
        setStudyMaterials((prev) => prev.filter((item) => item.id !== m.id));
        logActivity(`Deleted study material: ${m.title}`, 'warning');
        notify('Study material deleted.', 'info');
      },
    });
  };

  const isSafeUrl = (url?: string) =>
    Boolean(url && (/^https?:\/\//i.test(url) || url.startsWith('/')));

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Assignments & Study Materials</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Post coursework, collect and grade student submissions, and share course notes or video links.
          </p>
        </div>
        {canWrite && (
          <div className="flex items-center gap-2 self-start sm:self-auto">
            {subTab === 'assignments' ? (
              <button
                type="button"
                onClick={openNewAssignment}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap shrink-0"
              >
                <Plus size={15} /> Post Assignment
              </button>
            ) : (
              <button
                type="button"
                onClick={openNewMaterial}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap shrink-0"
              >
                <Plus size={15} /> Add Material
              </button>
            )}
          </div>
        )}
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <StatCard
          label="Total Assignments"
          value={String(stats.totalAssignments)}
          detail={`${stats.activeAssignments} open for submission`}
        />
        <StatCard
          label="Pending Grading"
          value={String(stats.pendingGrading)}
          detail="Submissions awaiting marks"
          tone={stats.pendingGrading > 0 ? 'warning' : 'positive'}
        />
        <StatCard
          label="Study Materials"
          value={String(stats.totalMaterials)}
          detail="Notes, slides & resources"
        />
      </div>

      <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col lg:flex-row gap-3 items-stretch lg:items-center">
        <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-lg shrink-0">
          <button
            type="button"
            onClick={() => setSubTab('assignments')}
            className={`px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
              subTab === 'assignments' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Assignments ({scopedAssignments.length})
          </button>
          <button
            type="button"
            onClick={() => setSubTab('materials')}
            className={`px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap ${
              subTab === 'materials' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Study Materials ({scopedMaterials.length})
          </button>
        </div>

        <div className="relative flex-1">
          <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder={subTab === 'assignments' ? 'Search assignment title...' : 'Search material title or type...'}
            className="w-full pl-9 pr-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:bg-white focus:border-navy-900"
          />
        </div>

        {!isTeacher && (
          <select
            value={courseFilter}
            onChange={(e) => setCourseFilter(e.target.value)}
            className="px-3 py-2 border border-slate-300 rounded-lg text-xs font-semibold bg-white text-slate-700"
          >
            <option value="All">All Courses</option>
            {courses.map((c) => (
              <option key={c.id} value={c.name}>
                {c.name}
              </option>
            ))}
          </select>
        )}
      </div>

      {subTab === 'assignments' ? (
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {scopedAssignments.length === 0 ? (
            <EmptyState
              title="No assignments posted"
              description="Create homework or lab assignments for your courses and track student submissions."
              actionLabel={canWrite ? 'Post First Assignment' : undefined}
              onAction={canWrite ? openNewAssignment : undefined}
            />
          ) : (
            <div className="divide-y divide-slate-100">
              {scopedAssignments.map((a) => {
                const enrolledInCourse = students.filter(
                  (s) => s.category === a.course && s.status === 'Active'
                );
                const subs = submissions.filter((s) => s.assignmentId === a.id);
                const gradedCount = subs.filter((s) => s.status === 'Graded').length;
                const isPastDue = a.dueDate < today;

                return (
                  <div key={a.id} className="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 hover:bg-slate-50/60">
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                        <span className="font-semibold text-navy-900">{a.course}</span>
                        <span>·</span>
                        <span className={`font-mono ${isPastDue ? 'text-rose-700 font-semibold' : ''}`}>
                          Due {a.dueDate}
                        </span>
                        <span>·</span>
                        <span className="font-mono">{a.maxMarks} marks</span>
                      </div>
                      <h3 className="text-base font-bold text-slate-900 mt-1">{a.title}</h3>
                      <p className="text-xs text-slate-600 mt-1 line-clamp-2">{a.instructions}</p>
                      <div className="flex flex-wrap items-center gap-3 mt-2 text-xs text-slate-500 tabular-nums">
                        <span>
                          Submitted: <strong className="text-slate-800">{subs.length}</strong> / {enrolledInCourse.length}
                        </span>
                        <span>·</span>
                        <span>
                          Graded: <strong className="text-emerald-700">{gradedCount}</strong>
                        </span>
                        {subs.length - gradedCount > 0 && (
                          <>
                            <span>·</span>
                            <span className="text-amber-700 font-semibold">
                              {subs.length - gradedCount} pending review
                            </span>
                          </>
                        )}
                      </div>
                    </div>

                    <div className="flex items-center gap-2 shrink-0">
                      <button
                        type="button"
                        onClick={() => openSubmissionsReview(a)}
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-navy-900 bg-slate-100 hover:bg-slate-200 rounded-lg whitespace-nowrap"
                      >
                        <CheckCircle2 size={14} /> Review Submissions ({subs.length})
                      </button>
                      {canWrite && (
                        <>
                          <button
                            type="button"
                            onClick={() => openEditAssignment(a)}
                            className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                            title="Edit"
                          >
                            <Edit size={15} />
                          </button>
                          <button
                            type="button"
                            onClick={() => handleDeleteAssignment(a)}
                            className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                            title="Delete"
                          >
                            <Trash2 size={15} />
                          </button>
                        </>
                      )}
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      ) : (
        <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
          {scopedMaterials.length === 0 ? (
            <EmptyState
              title="No study materials yet"
              description="Share lecture notes, slide decks, worksheets, and reference links with students."
              actionLabel={canWrite ? 'Add First Material' : undefined}
              onAction={canWrite ? openNewMaterial : undefined}
            />
          ) : (
            <div className="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:gap-px bg-slate-200">
              {scopedMaterials.map((m) => (
                <div key={m.id} className="bg-white p-5 flex flex-col justify-between gap-3">
                  <div>
                    <div className="flex items-center justify-between gap-2 text-xs text-slate-500">
                      <span className="inline-flex items-center gap-1.5 font-semibold text-navy-900">
                        {m.type === 'Video' ? <BookOpen size={13} /> : <FileText size={13} />}
                        {m.type} · {m.course}
                      </span>
                      <span className="font-mono">{m.date}</span>
                    </div>
                    <h3 className="text-sm font-bold text-slate-900 mt-2">{m.title}</h3>
                    <p className="text-xs text-slate-600 mt-1">{m.description}</p>
                  </div>
                  <div className="flex items-center justify-between gap-2 pt-3 border-t border-slate-100">
                    <span className="text-[11px] text-slate-400">By {m.uploadedBy}</span>
                    <div className="flex items-center gap-1.5">
                      {isSafeUrl(m.url) && (
                        <a
                          href={m.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-navy-900 bg-slate-100 hover:bg-slate-200 rounded-lg"
                        >
                          Open <ExternalLink size={12} />
                        </a>
                      )}
                      {canWrite && (
                        <>
                          <button
                            type="button"
                            onClick={() => openEditMaterial(m)}
                            className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                            title="Edit"
                          >
                            <Edit size={14} />
                          </button>
                          <button
                            type="button"
                            onClick={() => handleDeleteMaterial(m)}
                            className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                            title="Delete"
                          >
                            <Trash2 size={14} />
                          </button>
                        </>
                      )}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      )}

      {/* Assignment Modal */}
      {showAssignmentModal && (
        <Modal
          title={aForm.id ? 'Edit Assignment' : 'Post New Assignment'}
          onClose={() => setShowAssignmentModal(false)}
          size="md"
          footer={
            <>
              <button
                type="button"
                onClick={() => setShowAssignmentModal(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="assignment-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                Save Assignment
              </button>
            </>
          }
        >
          <form id="assignment-form" onSubmit={handleSaveAssignment} className="space-y-4 text-sm">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Assignment Title *</label>
              <input
                type="text"
                required
                value={aForm.title}
                onChange={(e) => setAForm({ ...aForm, title: e.target.value })}
                placeholder="e.g. Week 3 Lab: HTML Portfolio Page"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg"
              />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Course</label>
                <select
                  value={aForm.course}
                  onChange={(e) => setAForm({ ...aForm, course: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
                >
                  {availableCourses.map((c) => (
                    <option key={c.id} value={c.name}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Due Date *</label>
                <input
                  type="date"
                  required
                  value={aForm.dueDate}
                  onChange={(e) => setAForm({ ...aForm, dueDate: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Max Marks *</label>
                <input
                  type="number"
                  min={1}
                  required
                  value={aForm.maxMarks}
                  onChange={(e) => setAForm({ ...aForm, maxMarks: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono"
                />
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Instructions *</label>
              <textarea
                rows={4}
                required
                value={aForm.instructions}
                onChange={(e) => setAForm({ ...aForm, instructions: e.target.value })}
                placeholder="Describe tasks, deliverables, and submission requirements..."
                className="w-full px-3 py-2 border border-slate-300 rounded-lg resize-none"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Reference Link (optional)</label>
              <input
                type="url"
                value={aForm.attachmentUrl}
                onChange={(e) => setAForm({ ...aForm, attachmentUrl: e.target.value })}
                placeholder="https://..."
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
              />
            </div>
          </form>
        </Modal>
      )}

      {/* Study Material Modal */}
      {showMaterialModal && (
        <Modal
          title={mForm.id ? 'Edit Study Material' : 'Add Study Material'}
          onClose={() => setShowMaterialModal(false)}
          size="md"
          footer={
            <>
              <button
                type="button"
                onClick={() => setShowMaterialModal(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="material-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                Save Material
              </button>
            </>
          }
        >
          <form id="material-form" onSubmit={handleSaveMaterial} className="space-y-4 text-sm">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Title *</label>
              <input
                type="text"
                required
                value={mForm.title}
                onChange={(e) => setMForm({ ...mForm, title: e.target.value })}
                placeholder="e.g. Chapter 2: English Grammar Tenses Chart"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg"
              />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Course</label>
                <select
                  value={mForm.course}
                  onChange={(e) => setMForm({ ...mForm, course: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
                >
                  {availableCourses.map((c) => (
                    <option key={c.id} value={c.name}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Resource Type</label>
                <select
                  value={mForm.type}
                  onChange={(e) => setMForm({ ...mForm, type: e.target.value as MaterialType })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg bg-white text-xs"
                >
                  {MATERIAL_TYPES.map((t) => (
                    <option key={t} value={t}>
                      {t}
                    </option>
                  ))}
                </select>
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Summary / Notes</label>
              <textarea
                rows={3}
                value={mForm.description}
                onChange={(e) => setMForm({ ...mForm, description: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg resize-none"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Resource URL (optional)</label>
              <input
                type="url"
                value={mForm.url}
                onChange={(e) => setMForm({ ...mForm, url: e.target.value })}
                placeholder="https://drive.google.com/..."
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
              />
            </div>
          </form>
        </Modal>
      )}

      {/* Review Submissions Modal */}
      {reviewAssignment && (
        <Modal
          title={`Submissions: ${reviewAssignment.title}`}
          subtitle={`${reviewAssignment.course} · Max Marks: ${reviewAssignment.maxMarks} · Due ${reviewAssignment.dueDate}`}
          onClose={() => setReviewAssignment(null)}
          size="2xl"
          footer={
            <button
              type="button"
              onClick={() => setReviewAssignment(null)}
              className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
            >
              Close
            </button>
          }
        >
          <div className="space-y-4">
            {(() => {
              const subs = submissions.filter((s) => s.assignmentId === reviewAssignment.id);
              const enrolled = students.filter(
                (st) => st.category === reviewAssignment.course && st.status === 'Active'
              );
              const missingStudents = enrolled.filter(
                (st) => !subs.some((s) => s.studentId === st.id)
              );

              return (
                <>
                  {subs.length === 0 ? (
                    <EmptyState
                      title="No submissions yet"
                      description="Students can submit their answers directly from the Student Portal."
                    />
                  ) : (
                    <div className="space-y-3">
                      {subs.map((sub) => {
                        const student = students.find((st) => st.id === sub.studentId);
                        const draft = gradingDrafts[sub.id] || {
                          marks: sub.marks !== undefined ? String(sub.marks) : '',
                          feedback: sub.feedback || '',
                        };
                        return (
                          <div key={sub.id} className="border border-slate-200 rounded-xl p-4 bg-slate-50/50 space-y-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                              <div>
                                <p className="text-sm font-bold text-slate-900">
                                  {student?.name || `Student #${sub.studentId}`}{' '}
                                  <span className="font-mono text-xs font-normal text-slate-500">#{sub.studentId}</span>
                                </p>
                                <p className="text-[11px] font-mono text-slate-500">Submitted {sub.submittedDate}</p>
                              </div>
                              <span
                                className={`text-xs font-semibold ${
                                  sub.status === 'Graded' ? 'text-emerald-700' : 'text-amber-700'
                                }`}
                              >
                                {sub.status === 'Graded'
                                  ? `Graded: ${sub.marks}/${reviewAssignment.maxMarks}`
                                  : 'Awaiting Grade'}
                              </span>
                            </div>

                            <div className="bg-white border border-slate-200 rounded-lg p-3 text-xs text-slate-700 whitespace-pre-wrap">
                              {sub.content}
                              {isSafeUrl(sub.linkUrl) && (
                                <a
                                  href={sub.linkUrl}
                                  target="_blank"
                                  rel="noopener noreferrer"
                                  className="mt-2 inline-flex items-center gap-1 text-navy-800 font-semibold hover:underline"
                                >
                                  View Attachment <ExternalLink size={12} />
                                </a>
                              )}
                            </div>

                            {canWrite && (
                              <div className="grid grid-cols-1 sm:grid-cols-[110px_1fr_auto] gap-2 items-end">
                                <div>
                                  <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                                    Marks (/{reviewAssignment.maxMarks})
                                  </label>
                                  <input
                                    type="number"
                                    min={0}
                                    max={reviewAssignment.maxMarks}
                                    value={draft.marks}
                                    onChange={(e) =>
                                      setGradingDrafts((prev) => ({
                                        ...prev,
                                        [sub.id]: { ...draft, marks: e.target.value },
                                      }))
                                    }
                                    className="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs font-mono bg-white"
                                  />
                                </div>
                                <div>
                                  <label className="block text-[11px] font-semibold text-slate-600 mb-1">Feedback</label>
                                  <input
                                    type="text"
                                    value={draft.feedback}
                                    onChange={(e) =>
                                      setGradingDrafts((prev) => ({
                                        ...prev,
                                        [sub.id]: { ...draft, feedback: e.target.value },
                                      }))
                                    }
                                    placeholder="Great work, review section 2..."
                                    className="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs bg-white"
                                  />
                                </div>
                                <button
                                  type="button"
                                  onClick={() => handleGradeSubmission(sub, reviewAssignment.maxMarks)}
                                  className="px-3 py-1.5 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap"
                                >
                                  Save Grade
                                </button>
                              </div>
                            )}
                          </div>
                        );
                      })}
                    </div>
                  )}

                  {missingStudents.length > 0 && (
                    <div className="border-t border-slate-200 pt-4">
                      <p className="text-xs font-semibold text-slate-500 mb-2">
                        Not Yet Submitted ({missingStudents.length})
                      </p>
                      <p className="text-xs text-slate-600">
                        {missingStudents.map((st) => `${st.name} (#${st.id})`).join(' · ')}
                      </p>
                    </div>
                  )}
                </>
              );
            })()}
          </div>
        </Modal>
      )}
    </div>
  );
};
