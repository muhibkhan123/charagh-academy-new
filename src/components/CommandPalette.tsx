import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  ArrowRight,
  Banknote,
  Briefcase,
  ClipboardList,
  GraduationCap,
  LayoutDashboard,
  Search,
  UserPlus,
  X,
} from 'lucide-react';
import {
  AssessmentTest,
  FeePayment,
  InquiryLead,
  StaffProfile,
  Student,
  TabId,
} from '../types';
import { formatCurrency } from '../utils/helpers';

interface CommandItem {
  id: string;
  group: string;
  title: string;
  subtitle: string;
  icon: React.ReactNode;
  onSelect: () => void;
}

export const CommandPalette: React.FC<{
  open: boolean;
  onClose: () => void;
  navItems: { id: TabId; label: string }[];
  students: Student[];
  feePayments: FeePayment[];
  inquiries: InquiryLead[];
  tests: AssessmentTest[];
  staffProfiles: StaffProfile[];
  onNavigate: (tab: TabId) => void;
}> = ({
  open,
  onClose,
  navItems,
  students,
  feePayments,
  inquiries,
  tests,
  staffProfiles,
  onNavigate,
}) => {
  const [query, setQuery] = useState('');
  const [activeIndex, setActiveIndex] = useState(0);
  const inputRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (open) {
      setQuery('');
      setActiveIndex(0);
      setTimeout(() => inputRef.current?.focus(), 20);
    }
  }, [open]);

  const allowedIds = useMemo(() => new Set(navItems.map((n) => n.id)), [navItems]);

  const results = useMemo<CommandItem[]>(() => {
    const q = query.trim().toLowerCase();
    const items: CommandItem[] = [];

    // Navigation
    navItems.forEach((n) => {
      if (!q || n.label.toLowerCase().includes(q) || n.id.toLowerCase().includes(q)) {
        items.push({
          id: `nav-${n.id}`,
          group: 'Navigation',
          title: n.label,
          subtitle: 'Open module',
          icon: <LayoutDashboard size={15} className="text-navy-700" />,
          onSelect: () => {
            onNavigate(n.id);
            onClose();
          },
        });
      }
    });

    if (q) {
      if (allowedIds.has('students')) {
        students
          .filter(
            (s) =>
              s.name.toLowerCase().includes(q) ||
              String(s.id).includes(q) ||
              s.phone.toLowerCase().includes(q) ||
              s.category.toLowerCase().includes(q)
          )
          .slice(0, 6)
          .forEach((s) => {
            items.push({
              id: `stu-${s.id}`,
              group: 'Students',
              title: `${s.name} (#${s.id})`,
              subtitle: `${s.category} · ${s.phone || 'No phone'}`,
              icon: <GraduationCap size={15} className="text-emerald-700" />,
              onSelect: () => {
                onNavigate('students');
                onClose();
              },
            });
          });
      }

      if (allowedIds.has('fees')) {
        feePayments
          .filter(
            (p) =>
              p.receiptNo.toLowerCase().includes(q) ||
              p.studentName.toLowerCase().includes(q)
          )
          .slice(0, 4)
          .forEach((p) => {
            items.push({
              id: `pay-${p.id}`,
              group: 'Receipts',
              title: `${p.receiptNo} — ${p.studentName}`,
              subtitle: `${formatCurrency(p.amount)} · ${p.date}`,
              icon: <Banknote size={15} className="text-gold-600" />,
              onSelect: () => {
                onNavigate('fees');
                onClose();
              },
            });
          });
      }

      if (allowedIds.has('inquiries')) {
        inquiries
          .filter(
            (i) =>
              i.name.toLowerCase().includes(q) ||
              i.phone.toLowerCase().includes(q) ||
              i.course.toLowerCase().includes(q)
          )
          .slice(0, 4)
          .forEach((i) => {
            items.push({
              id: `inq-${i.id}`,
              group: 'Inquiries',
              title: i.name,
              subtitle: `${i.course} · ${i.status} · Follow-up ${i.followUpDate}`,
              icon: <UserPlus size={15} className="text-amber-700" />,
              onSelect: () => {
                onNavigate('inquiries');
                onClose();
              },
            });
          });
      }

      if (allowedIds.has('assessments')) {
        tests
          .filter((t) => t.title.toLowerCase().includes(q) || t.category.toLowerCase().includes(q))
          .slice(0, 4)
          .forEach((t) => {
            items.push({
              id: `test-${t.id}`,
              group: 'Assessments',
              title: t.title,
              subtitle: `${t.category} · ${t.questions.length} questions`,
              icon: <ClipboardList size={15} className="text-blue-700" />,
              onSelect: () => {
                onNavigate('assessments');
                onClose();
              },
            });
          });
      }

      if (allowedIds.has('hr_payroll')) {
        staffProfiles
          .filter(
            (st) =>
              st.name.toLowerCase().includes(q) ||
              st.designation.toLowerCase().includes(q)
          )
          .slice(0, 4)
          .forEach((st) => {
            items.push({
              id: `staff-${st.id}`,
              group: 'Staff',
              title: st.name,
              subtitle: `${st.designation} · ${st.department}`,
              icon: <Briefcase size={15} className="text-slate-600" />,
              onSelect: () => {
                onNavigate('hr_payroll');
                onClose();
              },
            });
          });
      }
    }

    return items.slice(0, 16);
  }, [query, navItems, allowedIds, students, feePayments, inquiries, tests, staffProfiles, onNavigate, onClose]);

  useEffect(() => {
    setActiveIndex(0);
  }, [query]);

  if (!open) return null;

  const handleKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === 'Escape') {
      onClose();
    } else if (e.key === 'ArrowDown') {
      e.preventDefault();
      setActiveIndex((prev) => (results.length > 0 ? (prev + 1) % results.length : 0));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      setActiveIndex((prev) => (results.length > 0 ? (prev - 1 + results.length) % results.length : 0));
    } else if (e.key === 'Enter' && results[activeIndex]) {
      e.preventDefault();
      results[activeIndex].onSelect();
    }
  };

  return (
    <div
      className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-start justify-center pt-[10vh] px-4 no-print"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div className="w-full max-w-xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden animate-modal">
        <div className="flex items-center gap-3 px-4 py-3 border-b border-slate-200">
          <Search size={17} className="text-slate-400 shrink-0" />
          <input
            ref={inputRef}
            type="text"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            onKeyDown={handleKeyDown}
            placeholder="Jump to module, student, receipt, inquiry, test, or staff..."
            className="flex-1 text-sm text-slate-900 outline-none placeholder:text-slate-400"
          />
          <button
            type="button"
            onClick={onClose}
            className="p-1 text-slate-400 hover:text-slate-700 rounded-md"
            aria-label="Close search"
          >
            <X size={16} />
          </button>
        </div>

        <div className="max-h-[55vh] overflow-y-auto py-2">
          {results.length === 0 ? (
            <div className="px-4 py-10 text-center text-sm text-slate-500">
              No matches found for &ldquo;{query}&rdquo;
            </div>
          ) : (
            results.map((item, idx) => {
              const isActive = idx === activeIndex;
              return (
                <button
                  key={item.id}
                  type="button"
                  onMouseEnter={() => setActiveIndex(idx)}
                  onClick={item.onSelect}
                  className={`w-full px-4 py-2.5 flex items-center gap-3 text-left transition-colors ${
                    isActive ? 'bg-slate-100' : 'hover:bg-slate-50'
                  }`}
                >
                  <div className="h-8 w-8 rounded-lg bg-white border border-slate-200 flex items-center justify-center shrink-0">
                    {item.icon}
                  </div>
                  <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold text-slate-900 truncate">{item.title}</p>
                    <p className="text-xs text-slate-500 truncate">{item.subtitle}</p>
                  </div>
                  <span className="text-[10px] font-semibold uppercase tracking-wide text-slate-400 shrink-0">
                    {item.group}
                  </span>
                  {isActive && <ArrowRight size={14} className="text-navy-900 shrink-0" />}
                </button>
              );
            })
          )}
        </div>

        <div className="px-4 py-2 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-[11px] text-slate-500">
          <span>Use ↑ ↓ arrows to navigate, Enter to open</span>
          <span className="font-mono">ESC to close</span>
        </div>
      </div>
    </div>
  );
};
