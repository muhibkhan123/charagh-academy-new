import React, { useMemo, useState } from 'react';
import {
  Award,
  Copy,
  Download,
  Edit,
  Plus,
  Printer,
  Search,
  Trash2,
  Upload,
} from 'lucide-react';
import {
  AcademySettings,
  AssessmentTest,
  ConfirmOptions,
  CourseItem,
  LogType,
  McqItem,
  Student,
  TestQuestion,
  TestResult,
  UserAccount,
} from '../types';
import {
  calculateGrade,
  computeDenseRanks,
  downloadCSV,
  downloadJSON,
  getResultTotals,
  hasPerm,
  todayISO,
} from '../utils/helpers';
import { EmptyState, Modal } from './UI';
import { ExamPaperPrintModal, HonorRollModal, ResultCertificateModal } from './PrintViews';

const SPEECH_CATEGORIES = [
  'Pronunciation & Accent',
  'Fluency & Coherence',
  'Grammar & Accuracy',
  'Vocabulary & Lexical Resource',
  'Presentation & Public Speaking',
  'Confidence & Voice Projection',
];

export const AssessmentsTab: React.FC<{
  tests: AssessmentTest[];
  setTests: React.Dispatch<React.SetStateAction<AssessmentTest[]>>;
  testResults: TestResult[];
  setTestResults: React.Dispatch<React.SetStateAction<TestResult[]>>;
  students: Student[];
  courses: CourseItem[];
  mcqBank: McqItem[];
  setMcqBank: React.Dispatch<React.SetStateAction<McqItem[]>>;
  currentUser: UserAccount;
  settings: AcademySettings;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  tests,
  setTests,
  testResults,
  setTestResults,
  students,
  courses,
  mcqBank,
  setMcqBank,
  currentUser,
  settings,
  logActivity,
  notify,
  confirmAction,
}) => {
  const canWrite = hasPerm(currentUser, 'assessmentsWrite');
  const isTeacher = currentUser.role === 'teacher';
  const defaultCategory = isTeacher && currentUser.category
    ? currentUser.category
    : courses[0]?.name || 'Computer Science';

  const [subTab, setSubTab] = useState<'manage' | 'mcq_bank' | 'results' | 'speech'>('manage');

  // Test creator/editor
  const [showTestForm, setShowTestForm] = useState(false);
  const [editingTestId, setEditingTestId] = useState<number | null>(null);
  const [creationMode, setCreationMode] = useState<'mcq_bank' | 'manual'>('mcq_bank');
  const [selectedBankIds, setSelectedBankIds] = useState<number[]>([]);
  const [bankMarksEach, setBankMarksEach] = useState(5);
  const [testForm, setTestForm] = useState<Omit<AssessmentTest, 'id'>>({
    title: '',
    category: defaultCategory,
    startDate: todayISO(),
    startTime: '09:00',
    endDate: todayISO(),
    endTime: '23:59',
    timePerQuestion: 60,
    isPublished: true,
    enforceWindow: false,
    shuffleQuestions: true,
    shuffleOptions: false,
    showAnswersAfterSubmit: true,
    passingPercentage: 50,
    speechMaxMarks: 10,
    questions: [],
  });

  // MCQ Bank state
  const [mcqSearch, setMcqSearch] = useState('');
  const [mcqFilterCat, setMcqFilterCat] = useState(isTeacher && currentUser.category ? currentUser.category : 'All');
  const [editingMcqId, setEditingMcqId] = useState<number | null>(null);
  const [mcqForm, setMcqForm] = useState({
    subject: defaultCategory,
    q: '',
    options: ['', '', '', ''],
    correct: 0,
  });

  // Results & Printing state
  const [selectedResultTest, setSelectedResultTest] = useState('All');
  const [printPaperTest, setPrintPaperTest] = useState<AssessmentTest | null>(null);
  const [showHonorRoll, setShowHonorRoll] = useState(false);
  const [certTarget, setCertTarget] = useState<{
    result: TestResult;
    mode: 'transcript' | 'certificate';
  } | null>(null);

  // Speech Grading state
  const [speechForm, setSpeechForm] = useState({
    testId: '',
    studentId: '',
    marks: '',
    maxMarks: '10',
    category: SPEECH_CATEGORIES[0],
    description: '',
  });
  const [editingSpeechResultId, setEditingSpeechResultId] = useState<number | null>(null);

  const myTests = useMemo(
    () => (isTeacher && currentUser.category ? tests.filter((t) => t.category === currentUser.category) : tests),
    [tests, isTeacher, currentUser]
  );

  const ranksMap = useMemo(() => computeDenseRanks(testResults), [testResults]);

  const filteredResults = useMemo(() => {
    return testResults
      .filter((r) => {
        const matchTest = selectedResultTest === 'All' || r.testId === Number(selectedResultTest);
        const inScope = myTests.some((t) => t.id === r.testId);
        return matchTest && inScope;
      })
      .sort((a, b) => {
        if (a.testId !== b.testId) return b.testId - a.testId;
        const rankA = ranksMap[a.id] ?? 999;
        const rankB = ranksMap[b.id] ?? 999;
        return rankA - rankB;
      });
  }, [testResults, selectedResultTest, myTests, ranksMap]);

  const resultAnalytics = useMemo(() => {
    if (filteredResults.length === 0) return null;
    const pcts = filteredResults.map((r) => getResultTotals(r).percentage);
    const highest = Math.max(...pcts);
    const lowest = Math.min(...pcts);
    const avg = pcts.reduce((s, p) => s + p, 0) / pcts.length;
    const passed = pcts.filter((p) => p >= 50).length;
    const passRate = (passed / pcts.length) * 100;
    const bands = [
      { label: '90–100%', count: pcts.filter((p) => p >= 90).length, color: 'bg-emerald-600' },
      { label: '80–89%', count: pcts.filter((p) => p >= 80 && p < 90).length, color: 'bg-emerald-400' },
      { label: '70–79%', count: pcts.filter((p) => p >= 70 && p < 80).length, color: 'bg-blue-500' },
      { label: '50–69%', count: pcts.filter((p) => p >= 50 && p < 70).length, color: 'bg-amber-500' },
      { label: '< 50%', count: pcts.filter((p) => p < 50).length, color: 'bg-rose-500' },
    ];
    return { highest, lowest, avg, passRate, bands };
  }, [filteredResults]);

  const filteredMcqs = useMemo(() => {
    const term = mcqSearch.trim().toLowerCase();
    return mcqBank.filter((m) => {
      if (isTeacher && currentUser.category && m.subject !== currentUser.category) return false;
      const matchCat = mcqFilterCat === 'All' || m.subject === mcqFilterCat;
      const matchSearch =
        !term || m.q.toLowerCase().includes(term) || m.options.some((o) => o.toLowerCase().includes(term));
      return matchCat && matchSearch;
    });
  }, [mcqBank, mcqSearch, mcqFilterCat, isTeacher, currentUser]);

  // --- TEST ACTIONS ---
  const openCreateTest = () => {
    setEditingTestId(null);
    setCreationMode('mcq_bank');
    setSelectedBankIds([]);
    setTestForm({
      title: '',
      category: defaultCategory,
      startDate: todayISO(),
      startTime: '09:00',
      endDate: todayISO(),
      endTime: '23:59',
      timePerQuestion: 60,
      isPublished: true,
      enforceWindow: false,
      shuffleQuestions: true,
      shuffleOptions: false,
      showAnswersAfterSubmit: true,
      passingPercentage: 50,
      speechMaxMarks: 10,
      questions: [],
    });
    setShowTestForm(true);
  };

  const openEditTest = (test: AssessmentTest) => {
    setEditingTestId(test.id);
    setCreationMode('manual');
    setSelectedBankIds([]);
    setTestForm({
      title: test.title,
      category: test.category,
      startDate: test.startDate,
      startTime: test.startTime,
      endDate: test.endDate,
      endTime: test.endTime,
      timePerQuestion: test.timePerQuestion,
      isPublished: test.isPublished,
      enforceWindow: test.enforceWindow,
      shuffleQuestions: test.shuffleQuestions ?? true,
      shuffleOptions: test.shuffleOptions ?? false,
      showAnswersAfterSubmit: test.showAnswersAfterSubmit ?? true,
      passingPercentage: test.passingPercentage ?? 50,
      speechMaxMarks: test.speechMaxMarks ?? 10,
      questions: test.questions.map((q) => ({ ...q, options: [...q.options] })),
    });
    setShowTestForm(true);
  };

  const duplicateTest = (test: AssessmentTest) => {
    const newId = tests.length > 0 ? Math.max(...tests.map((t) => t.id)) + 1 : 1;
    const copy: AssessmentTest = {
      ...test,
      id: newId,
      title: `${test.title} (Copy)`,
      isPublished: false,
      questions: test.questions.map((q) => ({ ...q, options: [...q.options] })),
    };
    setTests((prev) => [copy, ...prev]);
    logActivity(`Duplicated assessment "${test.title}" as draft.`, 'info');
    notify('Test duplicated as draft.', 'success');
  };

  const togglePublish = (test: AssessmentTest) => {
    setTests((prev) =>
      prev.map((t) => (t.id === test.id ? { ...t, isPublished: !t.isPublished } : t))
    );
    logActivity(`Set "${test.title}" status to ${test.isPublished ? 'Draft' : 'Published'}.`, 'info');
    notify(`"${test.title}" is now ${test.isPublished ? 'unpublished (draft)' : 'published'}.`, 'success');
  };

  const deleteTest = (test: AssessmentTest) => {
    confirmAction({
      title: 'Delete assessment?',
      message: `Delete "${test.title}"? Existing student score history will remain in results.`,
      confirmLabel: 'Delete Test',
      danger: true,
      onConfirm: () => {
        setTests((prev) => prev.filter((t) => t.id !== test.id));
        logActivity(`Deleted assessment "${test.title}" (#${test.id})`, 'error');
        notify('Assessment deleted.', 'info');
      },
    });
  };

  const handleSaveTest = (e: React.FormEvent) => {
    e.preventDefault();
    if (!canWrite) return;

    if (testForm.enforceWindow) {
      const start = new Date(`${testForm.startDate}T${testForm.startTime}`);
      const end = new Date(`${testForm.endDate}T${testForm.endTime}`);
      if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end <= start) {
        notify('Schedule end time must be after start time.', 'warning');
        return;
      }
    }

    let finalQuestions: TestQuestion[] = [];
    if (creationMode === 'mcq_bank') {
      const picked = mcqBank.filter((m) => selectedBankIds.includes(m.id));
      if (picked.length === 0) {
        notify('Select at least one MCQ from the bank.', 'warning');
        return;
      }
      finalQuestions = picked.map((m) => ({
        q: m.q,
        options: [...m.options],
        correct: m.correct,
        marks: Math.max(1, Number(bankMarksEach) || 5),
      }));
    } else {
      if (testForm.questions.length === 0) {
        notify('Add at least one question before saving.', 'warning');
        return;
      }
      finalQuestions = testForm.questions.map((q) => ({
        ...q,
        marks: Math.max(1, Number(q.marks) || 1),
      }));
    }

    if (editingTestId !== null) {
      setTests((prev) =>
        prev.map((t) =>
          t.id === editingTestId
            ? { ...testForm, id: editingTestId, timePerQuestion: Math.max(10, Number(testForm.timePerQuestion) || 60), questions: finalQuestions }
            : t
        )
      );
      logActivity(`Updated assessment "${testForm.title}"`, 'info');
      notify('Assessment updated.', 'success');
    } else {
      const newId = tests.length > 0 ? Math.max(...tests.map((t) => t.id)) + 1 : 1;
      setTests((prev) => [
        { ...testForm, id: newId, timePerQuestion: Math.max(10, Number(testForm.timePerQuestion) || 60), questions: finalQuestions },
        ...prev,
      ]);
      logActivity(`Created assessment "${testForm.title}" (${finalQuestions.length} questions)`, 'success');
      notify('Assessment created.', 'success');
    }

    setShowTestForm(false);
    setEditingTestId(null);
    setSelectedBankIds([]);
  };

  // --- MCQ BANK ACTIONS ---
  const handleSaveMcq = (e: React.FormEvent) => {
    e.preventDefault();
    if (editingMcqId !== null) {
      setMcqBank((prev) =>
        prev.map((m) =>
          m.id === editingMcqId ? { ...m, ...mcqForm, correct: Number(mcqForm.correct) } : m
        )
      );
      logActivity(`Edited MCQ #${editingMcqId}`, 'info');
      notify('MCQ updated in bank.', 'success');
      setEditingMcqId(null);
    } else {
      const newId = mcqBank.length > 0 ? Math.max(...mcqBank.map((m) => m.id)) + 1 : 1;
      setMcqBank((prev) => [{ id: newId, ...mcqForm, correct: Number(mcqForm.correct) }, ...prev]);
      logActivity(`Added new MCQ under ${mcqForm.subject}`, 'success');
      notify('Question added to MCQ Bank.', 'success');
    }
    setMcqForm({ subject: defaultCategory, q: '', options: ['', '', '', ''], correct: 0 });
  };

  const handleDeleteMcq = (id: number) => {
    confirmAction({
      title: 'Delete question?',
      message: 'Remove this question from the MCQ Bank? Published tests using a copy will not be affected.',
      confirmLabel: 'Delete',
      danger: true,
      onConfirm: () => {
        setMcqBank((prev) => prev.filter((m) => m.id !== id));
        logActivity(`Deleted MCQ #${id} from bank`, 'error');
        notify('Question removed from bank.', 'info');
      },
    });
  };

  const handleJsonImport = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
      try {
        const parsed = JSON.parse(String(reader.result));
        if (!Array.isArray(parsed)) throw new Error('JSON must be an array of question objects.');
        const baseId = Date.now();
        const items: McqItem[] = parsed.map((item, idx) => {
          if (!item.q || !Array.isArray(item.options) || item.options.length < 2 || item.correct === undefined) {
            throw new Error(`Row ${idx + 1} is missing q, options, or correct index.`);
          }
          return {
            id: baseId + idx,
            subject: item.subject || defaultCategory,
            q: String(item.q),
            options: item.options.slice(0, 4).map(String),
            correct: Number(item.correct),
          };
        });
        setMcqBank((prev) => [...items, ...prev]);
        logActivity(`Imported ${items.length} MCQs via JSON.`, 'success');
        notify(`Imported ${items.length} questions into MCQ Bank.`, 'success');
      } catch (err) {
        notify(`Import error: ${(err as Error).message}`, 'error');
      }
    };
    reader.readAsText(file);
    e.target.value = '';
  };

  // --- SPEECH GRADING ---
  const selectedSpeechTest = tests.find((t) => t.id === Number(speechForm.testId));
  const speechEligibleStudents = useMemo(() => {
    if (!selectedSpeechTest) return [];
    return students.filter((s) => s.category === selectedSpeechTest.category);
  }, [selectedSpeechTest, students]);

  const handleSaveSpeech = (e: React.FormEvent) => {
    e.preventDefault();
    if (!canWrite) return;
    const testIdNum = Number(speechForm.testId);
    const studentIdNum = Number(speechForm.studentId);
    const marks = Math.max(0, Number(speechForm.marks) || 0);
    const maxMarks = Math.max(1, Number(speechForm.maxMarks) || 10);

    if (!testIdNum || !studentIdNum) {
      notify('Select both an assessment and a student.', 'warning');
      return;
    }

    const testObj = tests.find((t) => t.id === testIdNum);
    const studentObj = students.find((s) => s.id === studentIdNum);
    const existing = testResults.find((r) => r.testId === testIdNum && r.studentId === studentIdNum);

    if (existing) {
      setTestResults((prev) =>
        prev.map((r) =>
          r.id === existing.id
            ? {
                ...r,
                speechMarks: marks,
                totalSpeechMax: maxMarks,
                speechCategory: speechForm.category,
                speechDescription: speechForm.description.trim(),
              }
            : r
        )
      );
    } else {
      const testMaxMcq = testObj
        ? testObj.questions.reduce((sum, q) => sum + (Number(q.marks) || 1), 0)
        : 0;
      const newRes: TestResult = {
        id: Date.now(),
        testId: testIdNum,
        testTitle: testObj?.title || 'Oral Assessment',
        studentId: studentIdNum,
        score: 0,
        total: testMaxMcq,
        speechMarks: marks,
        totalSpeechMax: maxMarks,
        speechCategory: speechForm.category,
        speechDescription: speechForm.description.trim(),
        date: todayISO(),
      };
      setTestResults((prev) => [newRes, ...prev]);
    }

    logActivity(`Saved speech evaluation (${marks}/${maxMarks}) for ${studentObj?.name || studentIdNum}`, 'success');
    notify('Speech marks saved.', 'success');
    setEditingSpeechResultId(null);
    setSpeechForm({ testId: '', studentId: '', marks: '', maxMarks: '10', category: SPEECH_CATEGORIES[0], description: '' });
  };

  const handleClearSpeech = (result: TestResult) => {
    confirmAction({
      title: 'Clear speech marks?',
      message: 'Remove the oral/speech marks and feedback from this student record?',
      confirmLabel: 'Clear Marks',
      danger: true,
      onConfirm: () => {
        setTestResults((prev) =>
          prev.map((r) =>
            r.id === result.id
              ? { ...r, speechMarks: 0, speechCategory: '', speechDescription: '' }
              : r
          )
        );
        logActivity(`Cleared speech marks for result #${result.id}`, 'warning');
        notify('Speech marks cleared.', 'info');
      },
    });
  };

  const exportResultsCsv = () => {
    downloadCSV(
      `TCA_Assessment_Results_${todayISO()}.csv`,
      ['Rank', 'Reg ID', 'Student Name', 'Assessment', 'MCQ Obtained', 'MCQ Total', 'Speech Obtained', 'Speech Total', 'Grand Total', 'Max Total', 'Percentage', 'Grade'],
      filteredResults.map((r) => {
        const s = students.find((st) => st.id === r.studentId);
        const { obtained, max, percentage } = getResultTotals(r);
        const g = calculateGrade(percentage);
        return [
          ranksMap[r.id] || '',
          r.studentId,
          s?.name || 'Unknown',
          r.testTitle,
          r.score,
          r.total,
          r.speechMarks || 0,
          r.totalSpeechMax || 0,
          obtained,
          max,
          `${percentage.toFixed(1)}%`,
          g.grade,
        ];
      })
    );
    notify('Assessment results CSV exported.', 'success');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Assessments & Results</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Build timed MCQ tests, manage your question bank, grade speech, and issue certificates.
          </p>
        </div>
        {canWrite && subTab === 'manage' && !showTestForm && (
          <button
            type="button"
            onClick={openCreateTest}
            className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap shrink-0 self-start sm:self-auto"
          >
            <Plus size={15} /> Create Test
          </button>
        )}
      </div>

      {/* Sub-navigation */}
      <div className="flex items-center gap-1 overflow-x-auto p-1 bg-slate-100 rounded-lg w-fit max-w-full">
        {[
          { id: 'manage', label: 'Tests Library' },
          { id: 'mcq_bank', label: `MCQ Bank (${mcqBank.length})` },
          { id: 'results', label: 'Standings & Ranks' },
          { id: 'speech', label: 'Speech Grading' },
        ].map((tab) => (
          <button
            key={tab.id}
            type="button"
            onClick={() => {
              setSubTab(tab.id as typeof subTab);
              setShowTestForm(false);
            }}
            className={`px-3.5 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap shrink-0 ${
              subTab === tab.id ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* --- MANAGE TESTS --- */}
      {subTab === 'manage' && !showTestForm && (
        myTests.length === 0 ? (
          <div className="bg-white border border-slate-200 rounded-xl">
            <EmptyState
              title="No assessments created yet"
              description="Assemble a test from the MCQ Bank or draft custom questions."
              actionLabel={canWrite ? 'Create First Test' : undefined}
              onAction={canWrite ? openCreateTest : undefined}
            />
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            {myTests.map((test) => {
              const totalMarks = test.questions.reduce((sum, q) => sum + (Number(q.marks) || 1), 0);
              const attempts = testResults.filter((r) => r.testId === test.id).length;
              return (
                <div key={test.id} className="bg-white border border-slate-200 rounded-xl p-5 flex flex-col justify-between gap-4">
                  <div>
                    <div className="flex items-center justify-between gap-2 text-xs">
                      <span className="text-slate-500 truncate">{test.category}</span>
                      <span className={`font-semibold shrink-0 ${test.isPublished ? 'text-emerald-700' : 'text-slate-400'}`}>
                        {test.isPublished ? 'Published' : 'Draft'}
                      </span>
                    </div>
                    <h3 className="text-base font-bold text-slate-900 mt-1.5 leading-snug">{test.title}</h3>
                    <div className="mt-4 space-y-1.5 text-xs text-slate-600 tabular-nums border-t border-slate-100 pt-3">
                      <div className="flex justify-between"><span>Questions</span><span className="font-mono font-semibold">{test.questions.length} ({totalMarks} marks)</span></div>
                      <div className="flex justify-between"><span>Time per question</span><span className="font-mono">{test.timePerQuestion}s</span></div>
                      <div className="flex justify-between"><span>Speech max marks</span><span className="font-mono">{test.speechMaxMarks ?? 10}</span></div>
                      <div className="flex justify-between"><span>Schedule</span><span>{test.enforceWindow ? `${test.startDate} – ${test.endDate}` : 'Always open'}</span></div>
                      <div className="flex justify-between"><span>Submissions</span><span className="font-mono font-semibold">{attempts}</span></div>
                    </div>
                  </div>

                  <div className="flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                    {canWrite ? (
                      <button
                        type="button"
                        onClick={() => togglePublish(test)}
                        className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${
                          test.isPublished
                            ? 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                            : 'bg-emerald-600 text-white hover:bg-emerald-700'
                        }`}
                      >
                        {test.isPublished ? 'Unpublish' : 'Publish'}
                      </button>
                    ) : <span />}

                    <div className="inline-flex items-center gap-1">
                      <button
                        type="button"
                        onClick={() => setPrintPaperTest(test)}
                        title="Print exam paper"
                        className="p-1.5 rounded-lg text-slate-500 hover:text-navy-900 hover:bg-slate-100"
                      >
                        <Printer size={15} />
                      </button>
                      {canWrite && (
                        <>
                          <button
                            type="button"
                            onClick={() => duplicateTest(test)}
                            title="Duplicate test"
                            className="p-1.5 rounded-lg text-slate-500 hover:text-navy-900 hover:bg-slate-100"
                          >
                            <Copy size={15} />
                          </button>
                          <button
                            type="button"
                            onClick={() => openEditTest(test)}
                            title="Edit test"
                            className="p-1.5 rounded-lg text-slate-500 hover:text-amber-700 hover:bg-amber-50"
                          >
                            <Edit size={15} />
                          </button>
                          <button
                            type="button"
                            onClick={() => deleteTest(test)}
                            title="Delete test"
                            className="p-1.5 rounded-lg text-slate-500 hover:text-rose-700 hover:bg-rose-50"
                          >
                            <Trash2 size={15} />
                          </button>
                        </>
                      )}
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )
      )}

      {/* --- CREATE / EDIT TEST FORM --- */}
      {subTab === 'manage' && showTestForm && (
        <form onSubmit={handleSaveTest} className="bg-white border border-slate-200 rounded-xl p-6 space-y-6">
          <div className="flex items-center justify-between border-b border-slate-200 pb-4">
            <h3 className="text-lg font-bold text-slate-900">
              {editingTestId ? 'Edit Assessment' : 'Create New Assessment'}
            </h3>
            <button
              type="button"
              onClick={() => setShowTestForm(false)}
              className="text-xs font-semibold text-slate-500 hover:text-slate-800"
            >
              Cancel
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-4 gap-4 text-sm">
            <div className="md:col-span-2">
              <label className="block text-xs font-semibold text-slate-700 mb-1">Test Title *</label>
              <input
                type="text"
                required
                value={testForm.title}
                onChange={(e) => setTestForm({ ...testForm, title: e.target.value })}
                placeholder="e.g. Midterm Computer Fundamentals"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-none focus:border-navy-900"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Course *</label>
              <select
                disabled={isTeacher}
                value={testForm.category}
                onChange={(e) => setTestForm({ ...testForm, category: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white disabled:bg-slate-100 outline-none focus:border-navy-900"
              >
                {courses.map((c) => (
                  <option key={c.id} value={c.name}>{c.name}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Seconds / MCQ *</label>
              <input
                type="number"
                min="10"
                required
                value={testForm.timePerQuestion}
                onChange={(e) => setTestForm({ ...testForm, timePerQuestion: Number(e.target.value) })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm outline-none focus:border-navy-900"
              />
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Passing %</label>
              <input
                type="number"
                min="1"
                max="100"
                value={testForm.passingPercentage ?? 50}
                onChange={(e) => setTestForm({ ...testForm, passingPercentage: Number(e.target.value) })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm outline-none focus:border-navy-900"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Max Speech Marks</label>
              <input
                type="number"
                min="0"
                value={testForm.speechMaxMarks ?? 10}
                onChange={(e) => setTestForm({ ...testForm, speechMaxMarks: Number(e.target.value) })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm outline-none focus:border-navy-900"
              />
            </div>
            <div className="md:col-span-2 flex flex-wrap items-center gap-4 pt-5 text-xs text-slate-700">
              <label className="inline-flex items-center gap-2 cursor-pointer">
                <input
                  type="checkbox"
                  checked={Boolean(testForm.shuffleQuestions)}
                  onChange={(e) => setTestForm({ ...testForm, shuffleQuestions: e.target.checked })}
                  className="rounded border-slate-300"
                />
                Shuffle questions
              </label>
              <label className="inline-flex items-center gap-2 cursor-pointer">
                <input
                  type="checkbox"
                  checked={Boolean(testForm.shuffleOptions)}
                  onChange={(e) => setTestForm({ ...testForm, shuffleOptions: e.target.checked })}
                  className="rounded border-slate-300"
                />
                Shuffle options
              </label>
              <label className="inline-flex items-center gap-2 cursor-pointer">
                <input
                  type="checkbox"
                  checked={Boolean(testForm.showAnswersAfterSubmit)}
                  onChange={(e) => setTestForm({ ...testForm, showAnswersAfterSubmit: e.target.checked })}
                  className="rounded border-slate-300"
                />
                Allow answer review
              </label>
            </div>
          </div>

          {/* Schedule window (Fixed e.target.checked bug!) */}
          <div className="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3">
            <label className="flex items-center gap-2.5 text-sm font-semibold text-slate-800 cursor-pointer">
              <input
                type="checkbox"
                checked={testForm.enforceWindow}
                onChange={(e) => setTestForm({ ...testForm, enforceWindow: e.target.checked })}
                className="h-4 w-4 rounded border-slate-300"
              />
              Restrict availability to a start/end schedule window
            </label>
            {testForm.enforceWindow && (
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-2">
                <div>
                  <label className="block text-xs text-slate-600 mb-1">Start Date</label>
                  <input
                    type="date"
                    required
                    value={testForm.startDate}
                    onChange={(e) => setTestForm({ ...testForm, startDate: e.target.value })}
                    className="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded-lg text-xs font-mono"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-600 mb-1">Start Time</label>
                  <input
                    type="time"
                    required
                    value={testForm.startTime}
                    onChange={(e) => setTestForm({ ...testForm, startTime: e.target.value })}
                    className="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded-lg text-xs font-mono"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-600 mb-1">End Date</label>
                  <input
                    type="date"
                    required
                    value={testForm.endDate}
                    onChange={(e) => setTestForm({ ...testForm, endDate: e.target.value })}
                    className="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded-lg text-xs font-mono"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-600 mb-1">End Time</label>
                  <input
                    type="time"
                    required
                    value={testForm.endTime}
                    onChange={(e) => setTestForm({ ...testForm, endTime: e.target.value })}
                    className="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded-lg text-xs font-mono"
                  />
                </div>
              </div>
            )}
          </div>

          {/* Question Assembly */}
          <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
              <h4 className="text-sm font-bold text-slate-900">Assemble Questions</h4>
              <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-lg">
                <button
                  type="button"
                  onClick={() => setCreationMode('mcq_bank')}
                  className={`px-3 py-1 text-xs font-semibold rounded-md ${
                    creationMode === 'mcq_bank' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600'
                  }`}
                >
                  Pick from MCQ Bank
                </button>
                <button
                  type="button"
                  onClick={() => setCreationMode('manual')}
                  className={`px-3 py-1 text-xs font-semibold rounded-md ${
                    creationMode === 'manual' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600'
                  }`}
                >
                  Manual Questions ({testForm.questions.length})
                </button>
              </div>
            </div>

            {creationMode === 'mcq_bank' ? (
              <div className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                  <span>Showing questions for <strong>{testForm.category}</strong> ({selectedBankIds.length} selected)</span>
                  <label className="inline-flex items-center gap-2">
                    Marks each:
                    <input
                      type="number"
                      min="1"
                      value={bankMarksEach}
                      onChange={(e) => setBankMarksEach(Number(e.target.value))}
                      className="w-16 px-2 py-1 border border-slate-300 rounded font-mono text-center"
                    />
                  </label>
                </div>
                <div className="border border-slate-200 rounded-xl divide-y divide-slate-100 max-h-72 overflow-y-auto custom-scrollbar">
                  {mcqBank.filter((m) => m.subject === testForm.category).map((m) => {
                    const checked = selectedBankIds.includes(m.id);
                    return (
                      <label key={m.id} className="flex items-start gap-3 p-3.5 hover:bg-slate-50 cursor-pointer text-sm">
                        <input
                          type="checkbox"
                          checked={checked}
                          onChange={() =>
                            setSelectedBankIds((prev) =>
                              checked ? prev.filter((id) => id !== m.id) : [...prev, m.id]
                            )
                          }
                          className="mt-1 h-4 w-4 rounded border-slate-300"
                        />
                        <div className="min-w-0">
                          <div className="font-medium text-slate-900">{m.q}</div>
                          <div className="text-xs text-slate-500 mt-0.5 truncate">{m.options.join(' · ')}</div>
                        </div>
                      </label>
                    );
                  })}
                  {mcqBank.filter((m) => m.subject === testForm.category).length === 0 && (
                    <div className="p-6 text-center text-xs text-slate-500">
                      No MCQs found for {testForm.category}. Switch to Manual Questions or add items in the MCQ Bank.
                    </div>
                  )}
                </div>
              </div>
            ) : (
              <div className="space-y-4">
                {testForm.questions.map((q, qi) => (
                  <div key={qi} className="p-4 border border-slate-200 rounded-xl bg-slate-50/50 space-y-3">
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-xs font-bold text-slate-600">Question {qi + 1}</span>
                      <div className="flex items-center gap-3 text-xs">
                        <label className="inline-flex items-center gap-1.5">
                          Marks:
                          <input
                            type="number"
                            min="1"
                            required
                            value={q.marks}
                            onChange={(e) => {
                              const next = [...testForm.questions];
                              next[qi] = { ...next[qi], marks: Number(e.target.value) };
                              setTestForm({ ...testForm, questions: next });
                            }}
                            className="w-16 px-2 py-1 border border-slate-300 bg-white rounded font-mono text-center"
                          />
                        </label>
                        <button
                          type="button"
                          onClick={() =>
                            setTestForm({
                              ...testForm,
                              questions: testForm.questions.filter((_, i) => i !== qi),
                            })
                          }
                          className="text-rose-600 font-semibold hover:underline"
                        >
                          Remove
                        </button>
                      </div>
                    </div>
                    <input
                      type="text"
                      required
                      value={q.q}
                      onChange={(e) => {
                        const next = [...testForm.questions];
                        next[qi] = { ...next[qi], q: e.target.value };
                        setTestForm({ ...testForm, questions: next });
                      }}
                      placeholder="Question prompt"
                      className="w-full px-3 py-2 border border-slate-300 bg-white rounded-lg text-sm outline-none focus:border-navy-900"
                    />
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                      {q.options.map((opt, oi) => (
                        <div key={oi} className="flex items-center gap-2">
                          <input
                            type="radio"
                            name={`q-correct-${qi}`}
                            checked={q.correct === oi}
                            onChange={() => {
                              const next = [...testForm.questions];
                              next[qi] = { ...next[qi], correct: oi };
                              setTestForm({ ...testForm, questions: next });
                            }}
                            title="Mark as correct option"
                          />
                          <input
                            type="text"
                            required
                            value={opt}
                            onChange={(e) => {
                              const next = [...testForm.questions];
                              const opts = [...next[qi].options];
                              opts[oi] = e.target.value;
                              next[qi] = { ...next[qi], options: opts };
                              setTestForm({ ...testForm, questions: next });
                            }}
                            placeholder={`Option ${oi + 1}`}
                            className={`w-full px-3 py-1.5 border rounded-lg text-xs outline-none ${
                              q.correct === oi ? 'border-emerald-500 bg-emerald-50' : 'border-slate-300 bg-white'
                            }`}
                          />
                        </div>
                      ))}
                    </div>
                  </div>
                ))}
                <button
                  type="button"
                  onClick={() =>
                    setTestForm({
                      ...testForm,
                      questions: [
                        ...testForm.questions,
                        { q: '', options: ['', '', '', ''], correct: 0, marks: 5 },
                      ],
                    })
                  }
                  className="w-full py-2.5 border border-dashed border-slate-300 rounded-xl text-xs font-semibold text-navy-900 hover:bg-slate-50"
                >
                  + Add Manual Question
                </button>
              </div>
            )}
          </div>

          <div className="flex justify-end gap-3 border-t border-slate-200 pt-4">
            <button
              type="button"
              onClick={() => setShowTestForm(false)}
              className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
            >
              Cancel
            </button>
            <button
              type="submit"
              className="px-5 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
            >
              {editingTestId ? 'Save Changes' : 'Publish Assessment'}
            </button>
          </div>
        </form>
      )}

      {/* --- MCQ BANK --- */}
      {subTab === 'mcq_bank' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <div className="lg:col-span-4 space-y-5">
            {canWrite && (
              <form onSubmit={handleSaveMcq} className="bg-white border border-slate-200 rounded-xl p-5 space-y-3.5 text-sm">
                <div className="flex items-center justify-between">
                  <h3 className="text-sm font-bold text-slate-900">
                    {editingMcqId ? 'Edit Question' : 'Add Question'}
                  </h3>
                  {editingMcqId && (
                    <button
                      type="button"
                      onClick={() => {
                        setEditingMcqId(null);
                        setMcqForm({ subject: defaultCategory, q: '', options: ['', '', '', ''], correct: 0 });
                      }}
                      className="text-xs text-slate-500 hover:underline"
                    >
                      Cancel
                    </button>
                  )}
                </div>

                <div>
                  <label className="block text-xs font-semibold text-slate-600 mb-1">Course / Subject</label>
                  <select
                    disabled={isTeacher}
                    value={mcqForm.subject}
                    onChange={(e) => setMcqForm({ ...mcqForm, subject: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white disabled:bg-slate-100"
                  >
                    {courses.map((c) => <option key={c.id} value={c.name}>{c.name}</option>)}
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-slate-600 mb-1">Question Prompt *</label>
                  <textarea
                    rows={2}
                    required
                    value={mcqForm.q}
                    onChange={(e) => setMcqForm({ ...mcqForm, q: e.target.value })}
                    className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs outline-none focus:border-navy-900 resize-none"
                  />
                </div>

                <div className="space-y-2">
                  <label className="block text-xs font-semibold text-slate-600">Options *</label>
                  {mcqForm.options.map((opt, idx) => (
                    <div key={idx} className="flex items-center gap-2">
                      <input
                        type="radio"
                        name="mcq-correct"
                        checked={mcqForm.correct === idx}
                        onChange={() => setMcqForm({ ...mcqForm, correct: idx })}
                        title="Correct option"
                      />
                      <input
                        type="text"
                        required
                        value={opt}
                        onChange={(e) => {
                          const next = [...mcqForm.options];
                          next[idx] = e.target.value;
                          setMcqForm({ ...mcqForm, options: next });
                        }}
                        placeholder={`Option ${idx + 1}`}
                        className="flex-1 px-2.5 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-navy-900"
                      />
                    </div>
                  ))}
                </div>

                <button
                  type="submit"
                  className="w-full py-2 bg-navy-900 hover:bg-navy-800 text-white text-xs font-semibold rounded-lg"
                >
                  {editingMcqId ? 'Update Question' : 'Save to Bank'}
                </button>
              </form>
            )}

            <div className="bg-white border border-slate-200 rounded-xl p-5 space-y-3">
              <h3 className="text-sm font-bold text-slate-900">Import / Export JSON</h3>
              <p className="text-xs text-slate-500">Bulk load questions or download a portable backup of the bank.</p>
              <div className="flex flex-col gap-2">
                {canWrite && (
                  <>
                    <input type="file" accept=".json" id="mcq-import-file" className="hidden" onChange={handleJsonImport} />
                    <label
                      htmlFor="mcq-import-file"
                      className="cursor-pointer inline-flex items-center justify-center gap-1.5 py-2 px-3 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg text-xs font-semibold text-slate-700"
                    >
                      <Upload size={14} /> Import JSON File
                    </label>
                  </>
                )}
                <button
                  type="button"
                  onClick={() => {
                    downloadJSON(`TCA_MCQ_Bank_${todayISO()}.json`, mcqBank);
                    notify('MCQ Bank JSON exported.', 'success');
                  }}
                  className="inline-flex items-center justify-center gap-1.5 py-2 px-3 bg-slate-100 hover:bg-slate-200 rounded-lg text-xs font-semibold text-slate-700"
                >
                  <Download size={14} /> Export Bank JSON
                </button>
              </div>
            </div>
          </div>

          <div className="lg:col-span-8 bg-white border border-slate-200 rounded-xl overflow-hidden flex flex-col">
            <div className="p-4 border-b border-slate-200 flex flex-col sm:flex-row gap-3">
              <div className="relative flex-1">
                <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                <input
                  type="text"
                  value={mcqSearch}
                  onChange={(e) => setMcqSearch(e.target.value)}
                  placeholder="Search question text or options..."
                  className="w-full pl-9 pr-3 py-1.5 border border-slate-300 rounded-lg text-xs outline-none focus:border-navy-900"
                />
              </div>
              {!isTeacher && (
                <select
                  value={mcqFilterCat}
                  onChange={(e) => setMcqFilterCat(e.target.value)}
                  className="px-3 py-1.5 border border-slate-300 rounded-lg text-xs bg-white outline-none"
                >
                  <option value="All">All Courses</option>
                  {courses.map((c) => <option key={c.id} value={c.name}>{c.name}</option>)}
                </select>
              )}
            </div>

            <div className="divide-y divide-slate-100 max-h-[65vh] overflow-y-auto custom-scrollbar">
              {filteredMcqs.length === 0 ? (
                <EmptyState title="No MCQs found" description="Add questions on the left or import a JSON question bank." />
              ) : (
                filteredMcqs.map((m) => (
                  <div key={m.id} className="p-4 space-y-2.5">
                    <div className="flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <p className="text-[11px] font-medium text-slate-500">{m.subject} · #{m.id}</p>
                        <p className="text-sm font-semibold text-slate-900 mt-0.5">{m.q}</p>
                      </div>
                      {canWrite && (
                        <div className="inline-flex items-center gap-1 shrink-0">
                          <button
                            type="button"
                            onClick={() => {
                              setEditingMcqId(m.id);
                              setMcqForm({
                                subject: m.subject,
                                q: m.q,
                                options: [...m.options, '', '', '', ''].slice(0, 4),
                                correct: m.correct,
                              });
                            }}
                            className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                            title="Edit question"
                          >
                            <Edit size={14} />
                          </button>
                          <button
                            type="button"
                            onClick={() => handleDeleteMcq(m.id)}
                            className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                            title="Delete question"
                          >
                            <Trash2 size={14} />
                          </button>
                        </div>
                      )}
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs">
                      {m.options.map((opt, idx) => (
                        <div
                          key={idx}
                          className={`px-2.5 py-1.5 rounded-md border ${
                            idx === m.correct
                              ? 'border-emerald-200 bg-emerald-50 text-emerald-800 font-semibold'
                              : 'border-slate-200 bg-slate-50/50 text-slate-600'
                          }`}
                        >
                          {String.fromCharCode(65 + idx)}. {opt}
                        </div>
                      ))}
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      )}

      {/* --- STANDINGS & RANKS --- */}
      {subTab === 'results' && (
        <div className="space-y-4">
          <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div className="flex items-center gap-3">
              <label className="text-xs font-semibold text-slate-700 whitespace-nowrap">Filter Test:</label>
              <select
                value={selectedResultTest}
                onChange={(e) => setSelectedResultTest(e.target.value)}
                className="px-3 py-1.5 border border-slate-300 bg-white rounded-lg text-xs outline-none focus:border-navy-900"
              >
                <option value="All">All Assessments</option>
                {myTests.map((t) => <option key={t.id} value={t.id}>{t.title}</option>)}
              </select>
            </div>
            <div className="flex items-center gap-2 self-start sm:self-auto">
              {filteredResults.length > 0 && (
                <button
                  type="button"
                  onClick={() => setShowHonorRoll(true)}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-gold-600 bg-gold-50 border border-gold-400/50 rounded-lg hover:bg-amber-100/70 whitespace-nowrap"
                >
                  <Printer size={14} /> Print Honor Roll
                </button>
              )}
              <button
                type="button"
                onClick={exportResultsCsv}
                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 whitespace-nowrap"
              >
                <Download size={14} /> Export CSV
              </button>
            </div>
          </div>

          {resultAnalytics && (
            <div className="bg-white border border-slate-200 rounded-xl p-5 grid grid-cols-1 lg:grid-cols-12 gap-5 items-center">
              <div className="lg:col-span-6 grid grid-cols-2 sm:grid-cols-4 gap-4 tabular-nums">
                <div>
                  <p className="text-[11px] font-medium text-slate-500">Highest</p>
                  <p className="text-xl font-bold font-mono text-emerald-700 mt-0.5">{resultAnalytics.highest.toFixed(1)}%</p>
                </div>
                <div>
                  <p className="text-[11px] font-medium text-slate-500">Class Avg</p>
                  <p className="text-xl font-bold font-mono text-navy-900 mt-0.5">{resultAnalytics.avg.toFixed(1)}%</p>
                </div>
                <div>
                  <p className="text-[11px] font-medium text-slate-500">Lowest</p>
                  <p className="text-xl font-bold font-mono text-slate-700 mt-0.5">{resultAnalytics.lowest.toFixed(1)}%</p>
                </div>
                <div>
                  <p className="text-[11px] font-medium text-slate-500">Pass Rate</p>
                  <p className="text-xl font-bold font-mono text-slate-900 mt-0.5">{resultAnalytics.passRate.toFixed(0)}%</p>
                </div>
              </div>
              <div className="lg:col-span-6 space-y-1.5">
                <p className="text-[11px] font-semibold text-slate-500">Score Distribution</p>
                <div className="flex items-end gap-2 h-14">
                  {resultAnalytics.bands.map((b) => {
                    const heightPct = filteredResults.length > 0 ? Math.max(8, (b.count / filteredResults.length) * 100) : 8;
                    return (
                      <div key={b.label} className="flex-1 flex flex-col items-center gap-1" title={`${b.label}: ${b.count} student(s)`}>
                        <div className="w-full h-10 bg-slate-100 rounded-md flex items-end overflow-hidden">
                          <div className={`w-full ${b.color} rounded-t-sm`} style={{ height: b.count > 0 ? `${heightPct}%` : '0%' }} />
                        </div>
                        <span className="text-[10px] font-mono text-slate-500">{b.label}</span>
                      </div>
                    );
                  })}
                </div>
              </div>
            </div>
          )}

          <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
            {filteredResults.length === 0 ? (
              <EmptyState title="No results recorded" description="Student submissions and speech evaluations appear here ranked automatically." />
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm whitespace-nowrap">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                    <tr>
                      <th className="py-3 px-5 font-semibold">Rank</th>
                      <th className="py-3 px-4 font-semibold">Student</th>
                      <th className="py-3 px-4 font-semibold">Assessment</th>
                      <th className="py-3 px-4 font-semibold text-right">MCQ</th>
                      <th className="py-3 px-4 font-semibold text-right">Speech</th>
                      <th className="py-3 px-4 font-semibold text-right">Total</th>
                      <th className="py-3 px-4 font-semibold text-right">Grade</th>
                      <th className="py-3 px-5 font-semibold text-right">Documents</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100 tabular-nums">
                    {filteredResults.map((r) => {
                      const s = students.find((st) => st.id === r.studentId);
                      const rank = ranksMap[r.id];
                      const { obtained, max, percentage } = getResultTotals(r);
                      const g = calculateGrade(percentage);
                      return (
                        <tr key={r.id} className="hover:bg-slate-50/70">
                          <td className="py-3 px-5 font-mono font-bold text-navy-900">#{rank}</td>
                          <td className="py-3 px-4">
                            <div className="font-semibold text-slate-900">{s?.name || 'Unknown'}</div>
                            <div className="text-xs font-mono text-slate-500">#{r.studentId}</div>
                          </td>
                          <td className="py-3 px-4 text-xs text-slate-600">{r.testTitle}</td>
                          <td className="py-3 px-4 text-right font-mono text-xs">{r.score}/{r.total}</td>
                          <td className="py-3 px-4 text-right font-mono text-xs text-amber-700">
                            {r.speechMarks || 0}/{r.totalSpeechMax || 0}
                          </td>
                          <td className="py-3 px-4 text-right font-mono text-xs font-bold text-slate-900">
                            {obtained}/{max} ({percentage.toFixed(0)}%)
                          </td>
                          <td className={`py-3 px-4 text-right text-xs font-bold ${g.colorClass}`}>
                            {g.grade}
                          </td>
                          <td className="py-3 px-5 text-right">
                            <div className="inline-flex items-center gap-1.5">
                              <button
                                type="button"
                                onClick={() => setCertTarget({ result: r, mode: 'transcript' })}
                                className="px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-md hover:bg-slate-50"
                              >
                                Card
                              </button>
                              <button
                                type="button"
                                onClick={() => setCertTarget({ result: r, mode: 'certificate' })}
                                className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-gold-600 bg-gold-50 border border-gold-400/50 rounded-md hover:bg-amber-100/70"
                              >
                                <Award size={12} /> Certificate
                              </button>
                            </div>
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
      )}

      {/* --- SPEECH GRADING --- */}
      {subTab === 'speech' && (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          <div className="lg:col-span-4">
            <form onSubmit={handleSaveSpeech} className="bg-white border border-slate-200 rounded-xl p-5 space-y-4 text-sm">
              <h3 className="text-sm font-bold text-slate-900">
                {editingSpeechResultId ? 'Edit Speech Marks' : 'Record Speech Evaluation'}
              </h3>

              {!canWrite ? (
                <p className="text-xs text-rose-600">You do not have permission to assign speech marks.</p>
              ) : (
                <>
                  <div>
                    <label className="block text-xs font-semibold text-slate-600 mb-1">Assessment *</label>
                    <select
                      required
                      value={speechForm.testId}
                      onChange={(e) => {
                        const t = tests.find((item) => item.id === Number(e.target.value));
                        setSpeechForm({
                          ...speechForm,
                          testId: e.target.value,
                          studentId: '',
                          maxMarks: String(t?.speechMaxMarks ?? 10),
                        });
                      }}
                      className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white"
                    >
                      <option value="">Select assessment...</option>
                      {myTests.map((t) => <option key={t.id} value={t.id}>{t.title}</option>)}
                    </select>
                  </div>

                  <div>
                    <label className="block text-xs font-semibold text-slate-600 mb-1">Student *</label>
                    <select
                      required
                      disabled={!speechForm.testId}
                      value={speechForm.studentId}
                      onChange={(e) => {
                        const existing = testResults.find(
                          (r) => r.testId === Number(speechForm.testId) && r.studentId === Number(e.target.value)
                        );
                        setSpeechForm((prev) => ({
                          ...prev,
                          studentId: e.target.value,
                          marks: existing ? String(existing.speechMarks || 0) : '',
                          maxMarks: existing ? String(existing.totalSpeechMax || prev.maxMarks) : prev.maxMarks,
                          category: existing?.speechCategory || prev.category,
                          description: existing?.speechDescription || '',
                        }));
                      }}
                      className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white disabled:bg-slate-100"
                    >
                      <option value="">Select enrolled student...</option>
                      {speechEligibleStudents.map((s) => (
                        <option key={s.id} value={s.id}>{s.name} (#{s.id})</option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label className="block text-xs font-semibold text-slate-600 mb-1">Evaluation Criterion</label>
                    <select
                      value={speechForm.category}
                      onChange={(e) => setSpeechForm({ ...speechForm, category: e.target.value })}
                      className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white"
                    >
                      {SPEECH_CATEGORIES.map((c) => <option key={c} value={c}>{c}</option>)}
                    </select>
                  </div>

                  <div className="grid grid-cols-2 gap-3">
                    <div>
                      <label className="block text-xs font-semibold text-slate-600 mb-1">Marks Obtained *</label>
                      <input
                        type="number"
                        min="0"
                        max={Number(speechForm.maxMarks) || 100}
                        required
                        value={speechForm.marks}
                        onChange={(e) => setSpeechForm({ ...speechForm, marks: e.target.value })}
                        className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold text-slate-600 mb-1">Max Marks *</label>
                      <input
                        type="number"
                        min="1"
                        required
                        value={speechForm.maxMarks}
                        onChange={(e) => setSpeechForm({ ...speechForm, maxMarks: e.target.value })}
                        className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                      />
                    </div>
                  </div>

                  <div>
                    <label className="block text-xs font-semibold text-slate-600 mb-1">Instructor Feedback</label>
                    <textarea
                      rows={3}
                      value={speechForm.description}
                      onChange={(e) => setSpeechForm({ ...speechForm, description: e.target.value })}
                      placeholder="Pronunciation, clarity, and pacing feedback..."
                      className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs resize-none"
                    />
                  </div>

                  <button
                    type="submit"
                    className="w-full py-2 bg-navy-900 hover:bg-navy-800 text-white text-xs font-semibold rounded-lg"
                  >
                    Save Speech Marks
                  </button>
                </>
              )}
            </form>
          </div>

          <div className="lg:col-span-8 bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div className="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
              <h3 className="text-sm font-bold text-slate-900">Evaluation History</h3>
              <span className="text-xs text-slate-500">{testResults.filter((r) => myTests.some((t) => t.id === r.testId)).length} records</span>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Student</th>
                    <th className="py-3 px-4 font-semibold">Assessment</th>
                    <th className="py-3 px-4 font-semibold">Category & Remarks</th>
                    <th className="py-3 px-4 font-semibold text-right">Score</th>
                    <th className="py-3 px-5 font-semibold text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {testResults
                    .filter((r) => myTests.some((t) => t.id === r.testId))
                    .map((r) => {
                      const s = students.find((st) => st.id === r.studentId);
                      return (
                        <tr key={r.id} className="hover:bg-slate-50/70">
                          <td className="py-3 px-5">
                            <div className="font-semibold text-slate-900">{s?.name || 'Unknown'}</div>
                            <div className="text-xs font-mono text-slate-500">#{r.studentId}</div>
                          </td>
                          <td className="py-3 px-4 text-xs text-slate-600">{r.testTitle}</td>
                          <td className="py-3 px-4 text-xs text-slate-600 max-w-xs whitespace-normal">
                            {r.speechCategory ? (
                              <>
                                <span className="font-semibold text-slate-800">{r.speechCategory}</span>
                                {r.speechDescription && <p className="text-slate-500 mt-0.5">{r.speechDescription}</p>}
                              </>
                            ) : (
                              <span className="text-slate-400">Not graded yet</span>
                            )}
                          </td>
                          <td className="py-3 px-4 text-right font-mono text-xs font-bold text-amber-700">
                            {r.speechMarks || 0}/{r.totalSpeechMax || 0}
                          </td>
                          <td className="py-3 px-5 text-right">
                            {canWrite && (
                              <div className="inline-flex items-center gap-1">
                                <button
                                  type="button"
                                  onClick={() => {
                                    setEditingSpeechResultId(r.id);
                                    setSpeechForm({
                                      testId: String(r.testId),
                                      studentId: String(r.studentId),
                                      marks: String(r.speechMarks || 0),
                                      maxMarks: String(r.totalSpeechMax || 10),
                                      category: r.speechCategory || SPEECH_CATEGORIES[0],
                                      description: r.speechDescription || '',
                                    });
                                  }}
                                  className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                                  title="Edit"
                                >
                                  <Edit size={14} />
                                </button>
                                {(r.speechMarks || 0) > 0 && (
                                  <button
                                    type="button"
                                    onClick={() => handleClearSpeech(r)}
                                    className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                                    title="Clear"
                                  >
                                    <Trash2 size={14} />
                                  </button>
                                )}
                              </div>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {printPaperTest && (
        <ExamPaperPrintModal
          test={printPaperTest}
          settings={settings}
          onClose={() => setPrintPaperTest(null)}
        />
      )}

      {certTarget && (
        <ResultCertificateModal
          mode={certTarget.mode}
          result={certTarget.result}
          student={students.find((s) => s.id === certTarget.result.studentId)}
          rank={ranksMap[certTarget.result.id]}
          settings={settings}
          onClose={() => setCertTarget(null)}
        />
      )}

      {showHonorRoll && (
        <HonorRollModal
          testTitle={
            selectedResultTest === 'All'
              ? 'All Academy Assessments'
              : myTests.find((t) => t.id === Number(selectedResultTest))?.title || 'Assessment Results'
          }
          results={filteredResults}
          students={students}
          ranks={ranksMap}
          settings={settings}
          onClose={() => setShowHonorRoll(false)}
        />
      )}
    </div>
  );
};
