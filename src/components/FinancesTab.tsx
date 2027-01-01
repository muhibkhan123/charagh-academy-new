import React, { useMemo, useState } from 'react';
import { Download, Edit, Plus, Repeat, Search, Trash2 } from 'lucide-react';
import { ConfirmOptions, LedgerTransaction, LogType, RecurringExpense } from '../types';
import { currentMonthKey, downloadCSV, formatCurrency, todayISO } from '../utils/helpers';
import { EmptyState, Modal, StatCard } from './UI';

const INCOME_CATEGORIES = ['Student Fees', 'Admission Fees', 'Exam Fees', 'Donations', 'Other Income'];
const EXPENSE_CATEGORIES = [
  'Salaries',
  'Building Rent',
  'Electricity Bill',
  'Internet Bill',
  'Stationery & Printing',
  'Marketing & Ads',
  'Maintenance & Repairs',
  'Other Expenses',
];

export const FinancesTab: React.FC<{
  transactions: LedgerTransaction[];
  setTransactions: React.Dispatch<React.SetStateAction<LedgerTransaction[]>>;
  recurringExpenses: RecurringExpense[];
  setRecurringExpenses: React.Dispatch<React.SetStateAction<RecurringExpense[]>>;
  logActivity: (action: string, type?: LogType) => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({
  transactions,
  setTransactions,
  recurringExpenses,
  setRecurringExpenses,
  logActivity,
  notify,
  confirmAction,
}) => {
  const thisMonth = currentMonthKey();
  const [filterType, setFilterType] = useState<'all' | 'income' | 'expense'>('all');
  const [filterCat, setFilterCat] = useState('all');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [searchTerm, setSearchTerm] = useState('');

  const [showModal, setShowModal] = useState(false);
  const [showRecModal, setShowRecModal] = useState(false);
  const [recForm, setRecForm] = useState({
    id: null as number | null,
    title: '',
    category: 'Building Rent',
    amount: '',
    dayOfMonth: 1,
  });
  const [form, setForm] = useState<{
    id: number | null;
    type: 'income' | 'expense';
    amount: string;
    category: string;
    description: string;
    date: string;
  }>({
    id: null,
    type: 'expense',
    amount: '',
    category: 'Salaries',
    description: '',
    date: todayISO(),
  });

  const filteredTx = useMemo(() => {
    const term = searchTerm.trim().toLowerCase();
    return transactions
      .filter((t) => {
        const matchType = filterType === 'all' || t.type === filterType;
        const matchCat = filterCat === 'all' || t.category === filterCat;
        const matchFrom = !dateFrom || t.date >= dateFrom;
        const matchTo = !dateTo || t.date <= dateTo;
        const matchSearch =
          !term ||
          t.description.toLowerCase().includes(term) ||
          t.category.toLowerCase().includes(term) ||
          (t.referenceReceipt || '').toLowerCase().includes(term);
        return matchType && matchCat && matchFrom && matchTo && matchSearch;
      })
      .sort((a, b) => b.date.localeCompare(a.date));
  }, [transactions, filterType, filterCat, dateFrom, dateTo, searchTerm]);

  const totals = useMemo(() => {
    const income = filteredTx.filter((t) => t.type === 'income').reduce((s, t) => s + Number(t.amount), 0);
    const expense = filteredTx.filter((t) => t.type === 'expense').reduce((s, t) => s + Number(t.amount), 0);
    const net = income - expense;
    const margin = income > 0 ? ((net / income) * 100).toFixed(1) : '0.0';
    return { income, expense, net, margin };
  }, [filteredTx]);

  const expenseBreakdown = useMemo(() => {
    const map = new Map<string, number>();
    filteredTx
      .filter((t) => t.type === 'expense')
      .forEach((t) => map.set(t.category, (map.get(t.category) || 0) + Number(t.amount)));
    return Array.from(map.entries()).sort((a, b) => b[1] - a[1]);
  }, [filteredTx]);

  const openNew = () => {
    setForm({
      id: null,
      type: 'expense',
      amount: '',
      category: 'Salaries',
      description: '',
      date: todayISO(),
    });
    setShowModal(true);
  };

  const openEdit = (tx: LedgerTransaction) => {
    setForm({
      id: tx.id,
      type: tx.type,
      amount: String(tx.amount),
      category: tx.category,
      description: tx.description,
      date: tx.date,
    });
    setShowModal(true);
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    const amount = Number(form.amount);
    if (!amount || amount <= 0) {
      notify('Enter a valid positive amount.', 'warning');
      return;
    }

    if (form.id !== null) {
      setTransactions((prev) =>
        prev.map((t) =>
          t.id === form.id
            ? { ...t, type: form.type, amount, category: form.category, description: form.description.trim(), date: form.date }
            : t
        )
      );
      logActivity(`Updated ledger entry: ${form.description.trim()}`, 'warning');
      notify('Ledger entry updated.', 'success');
    } else {
      setTransactions((prev) => [
        {
          id: Date.now(),
          type: form.type,
          amount,
          category: form.category,
          description: form.description.trim(),
          date: form.date,
        },
        ...prev,
      ]);
      logActivity(`Logged ${form.type}: ${form.description.trim()} (${formatCurrency(amount)})`, 'success');
      notify('Transaction saved.', 'success');
    }
    setShowModal(false);
  };

  const handleDelete = (tx: LedgerTransaction) => {
    confirmAction({
      title: 'Delete ledger entry?',
      message: `Remove "${tx.description}" (${formatCurrency(tx.amount)}) from the accounting ledger?`,
      confirmLabel: 'Delete Entry',
      danger: true,
      onConfirm: () => {
        setTransactions((prev) => prev.filter((t) => t.id !== tx.id));
        logActivity(`Deleted ledger entry: ${tx.description}`, 'error');
        notify('Transaction deleted.', 'info');
      },
    });
  };

  const handleExport = () => {
    downloadCSV(
      `TCA_Ledger_${todayISO()}.csv`,
      ['Date', 'Type', 'Category', 'Description', 'Receipt Ref', 'Amount'],
      filteredTx.map((t) => [t.date, t.type, t.category, t.description, t.referenceReceipt || '', t.amount])
    );
    logActivity('Exported income & expenses ledger CSV.', 'info');
    notify('Ledger CSV downloaded.', 'success');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Income & Expenses Ledger</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Track campus revenue, salaries, rent, utilities, and net treasury balance.
          </p>
        </div>
        <div className="flex items-center gap-2 shrink-0">
          <button
            type="button"
            onClick={handleExport}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 whitespace-nowrap"
          >
            <Download size={14} /> Export CSV
          </button>
          <button
            type="button"
            onClick={openNew}
            className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800 whitespace-nowrap"
          >
            <Plus size={15} /> Log Transaction
          </button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <StatCard label="Total Income" value={formatCurrency(totals.income)} tone="positive" />
        <StatCard label="Total Expenses" value={formatCurrency(totals.expense)} tone="danger" />
        <StatCard
          label="Net Balance"
          value={formatCurrency(totals.net)}
          detail={`${totals.net >= 0 ? 'Operating surplus' : 'Operating deficit'} · ${totals.margin}% margin`}
          tone={totals.net >= 0 ? 'positive' : 'danger'}
        />
      </div>

      {/* Filters */}
      <div className="bg-white border border-slate-200 rounded-xl p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
        <div className="relative lg:col-span-2">
          <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            placeholder="Search description, category, receipt..."
            className="w-full pl-9 pr-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:bg-white focus:border-navy-900"
          />
        </div>
        <select
          value={filterType}
          onChange={(e) => {
            setFilterType(e.target.value as 'all' | 'income' | 'expense');
            setFilterCat('all');
          }}
          className="px-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:border-navy-900"
        >
          <option value="all">All Types</option>
          <option value="income">Income Only</option>
          <option value="expense">Expense Only</option>
        </select>
        <select
          value={filterCat}
          onChange={(e) => setFilterCat(e.target.value)}
          className="px-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:border-navy-900"
        >
          <option value="all">All Categories</option>
          {filterType !== 'expense' && INCOME_CATEGORIES.map((c) => <option key={c} value={c}>{c}</option>)}
          {filterType !== 'income' && EXPENSE_CATEGORIES.map((c) => <option key={c} value={c}>{c}</option>)}
        </select>
        <input
          type="date"
          value={dateFrom}
          onChange={(e) => setDateFrom(e.target.value)}
          aria-label="From date"
          className="px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono bg-slate-50/70 outline-none focus:border-navy-900"
        />
        <input
          type="date"
          value={dateTo}
          onChange={(e) => setDateTo(e.target.value)}
          aria-label="To date"
          className="px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono bg-slate-50/70 outline-none focus:border-navy-900"
        />
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div className="lg:col-span-8 bg-white border border-slate-200 rounded-xl overflow-hidden">
          {filteredTx.length === 0 ? (
            <EmptyState
              title="No transactions match"
              description="Try clearing date or category filters, or log a new entry."
              actionLabel="Log Transaction"
              onAction={openNew}
            />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm whitespace-nowrap">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                  <tr>
                    <th className="py-3 px-5 font-semibold">Date</th>
                    <th className="py-3 px-4 font-semibold">Category</th>
                    <th className="py-3 px-4 font-semibold">Description</th>
                    <th className="py-3 px-4 font-semibold text-right">Amount</th>
                    <th className="py-3 px-5 font-semibold text-right">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 tabular-nums">
                  {filteredTx.map((tx) => {
                    const isInc = tx.type === 'income';
                    return (
                      <tr key={tx.id} className="hover:bg-slate-50/70">
                        <td className="py-3 px-5 font-mono text-xs text-slate-500">{tx.date}</td>
                        <td className="py-3 px-4">
                          <div className="text-xs font-semibold text-slate-800">{tx.category}</div>
                          <div className="text-[11px] text-slate-400">{isInc ? 'Income' : 'Expense'}</div>
                        </td>
                        <td className="py-3 px-4 text-xs text-slate-600 max-w-xs truncate" title={tx.description}>
                          {tx.description}
                        </td>
                        <td className={`py-3 px-4 text-right font-mono text-xs font-bold ${isInc ? 'text-emerald-700' : 'text-rose-700'}`}>
                          {isInc ? '+' : '-'} {formatCurrency(tx.amount)}
                        </td>
                        <td className="py-3 px-5 text-right">
                          <div className="inline-flex items-center gap-1">
                            <button
                              type="button"
                              onClick={() => openEdit(tx)}
                              className="p-1.5 text-slate-400 hover:text-amber-700 hover:bg-amber-50 rounded-lg"
                              title="Edit"
                            >
                              <Edit size={15} />
                            </button>
                            <button
                              type="button"
                              onClick={() => handleDelete(tx)}
                              className="p-1.5 text-slate-400 hover:text-rose-700 hover:bg-rose-50 rounded-lg"
                              title="Delete"
                            >
                              <Trash2 size={15} />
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

        <div className="lg:col-span-4 space-y-6">
          <div className="bg-white border border-slate-200 rounded-xl p-5">
            <h3 className="text-sm font-bold text-slate-900 mb-4">Expense Breakdown</h3>
            {expenseBreakdown.length === 0 ? (
              <p className="text-xs text-slate-500">No expenses in current filter.</p>
            ) : (
              <div className="space-y-3.5 tabular-nums">
                {expenseBreakdown.map(([cat, amt]) => {
                  const pct = totals.expense > 0 ? (amt / totals.expense) * 100 : 0;
                  return (
                    <div key={cat}>
                      <div className="flex justify-between text-xs mb-1">
                        <span className="font-medium text-slate-700 truncate pr-2">{cat}</span>
                        <span className="font-mono font-semibold text-slate-900 shrink-0">{formatCurrency(amt)}</span>
                      </div>
                      <div className="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                        <div className="h-full bg-amber-500 rounded-full" style={{ width: `${pct}%` }} />
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </div>

          <div className="bg-white border border-slate-200 rounded-xl p-5 space-y-4">
            <div className="flex items-center justify-between gap-2">
              <div className="flex items-center gap-1.5">
                <Repeat size={15} className="text-navy-900" />
                <h3 className="text-sm font-bold text-slate-900">Recurring Bills</h3>
              </div>
              <button
                type="button"
                onClick={() => {
                  setRecForm({ id: null, title: '', category: 'Building Rent', amount: '', dayOfMonth: 1 });
                  setShowRecModal(true);
                }}
                className="text-xs font-semibold text-navy-900 hover:underline"
              >
                + Template
              </button>
            </div>
            {recurringExpenses.length === 0 ? (
              <p className="text-xs text-slate-500">Save monthly rent, internet, or utility templates for one-click posting.</p>
            ) : (
              <div className="space-y-2.5">
                {recurringExpenses.map((rec) => {
                  const alreadyPosted = rec.lastPostedMonth === thisMonth;
                  return (
                    <div key={rec.id} className="p-3 border border-slate-200 rounded-lg bg-slate-50/50 space-y-2">
                      <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                          <p className="text-xs font-bold text-slate-900 truncate">{rec.title}</p>
                          <p className="text-[11px] text-slate-500 tabular-nums">
                            {rec.category} · Day {rec.dayOfMonth}
                          </p>
                        </div>
                        <span className="font-mono text-xs font-bold text-slate-900 shrink-0">
                          {formatCurrency(rec.amount)}
                        </span>
                      </div>
                      <div className="flex items-center justify-between gap-2">
                        {alreadyPosted ? (
                          <span className="text-[11px] font-semibold text-emerald-700">Posted for {thisMonth}</span>
                        ) : (
                          <button
                            type="button"
                            onClick={() => {
                              const date = todayISO();
                              setTransactions((prev) => [
                                {
                                  id: Date.now() + Math.floor(Math.random() * 1000),
                                  type: 'expense',
                                  amount: rec.amount,
                                  category: rec.category,
                                  description: `${rec.title} (${thisMonth})`,
                                  date,
                                },
                                ...prev,
                              ]);
                              setRecurringExpenses((prev) =>
                                prev.map((r) => (r.id === rec.id ? { ...r, lastPostedMonth: thisMonth } : r))
                              );
                              logActivity(`Posted recurring bill: ${rec.title} (${formatCurrency(rec.amount)})`, 'info');
                              notify(`Posted "${rec.title}" for ${thisMonth}.`, 'success');
                            }}
                            className="px-2.5 py-1 text-[11px] font-semibold text-white bg-navy-900 rounded-md hover:bg-navy-800"
                          >
                            Post {thisMonth}
                          </button>
                        )}
                        <button
                          type="button"
                          onClick={() =>
                            confirmAction({
                              title: 'Remove recurring template?',
                              message: `Delete "${rec.title}" from recurring bills?`,
                              confirmLabel: 'Remove',
                              danger: true,
                              onConfirm: () => setRecurringExpenses((prev) => prev.filter((r) => r.id !== rec.id)),
                            })
                          }
                          className="p-1 text-slate-400 hover:text-rose-700 rounded"
                          title="Delete template"
                        >
                          <Trash2 size={13} />
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}
          </div>
        </div>
      </div>

      {showModal && (
        <Modal
          title={form.id ? 'Edit Transaction' : 'Log Transaction'}
          onClose={() => setShowModal(false)}
          size="md"
          footer={
            <>
              <button
                type="button"
                onClick={() => setShowModal(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="tx-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg hover:bg-navy-800"
              >
                Save Transaction
              </button>
            </>
          }
        >
          <form id="tx-form" onSubmit={handleSave} className="space-y-4 text-sm">
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Type</label>
                <select
                  value={form.type}
                  onChange={(e) => {
                    const nextType = e.target.value as 'income' | 'expense';
                    setForm({
                      ...form,
                      type: nextType,
                      category: nextType === 'income' ? INCOME_CATEGORIES[0] : EXPENSE_CATEGORIES[0],
                    });
                  }}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white outline-none focus:border-navy-900"
                >
                  <option value="expense">Expense (-)</option>
                  <option value="income">Income (+)</option>
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Category</label>
                <select
                  value={form.category}
                  onChange={(e) => setForm({ ...form, category: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white outline-none focus:border-navy-900"
                >
                  {(form.type === 'income' ? INCOME_CATEGORIES : EXPENSE_CATEGORIES).map((c) => (
                    <option key={c} value={c}>{c}</option>
                  ))}
                </select>
              </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Amount (Rs.) *</label>
                <input
                  type="number"
                  required
                  min="1"
                  value={form.amount}
                  onChange={(e) => setForm({ ...form, amount: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm outline-none focus:border-navy-900"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Date *</label>
                <input
                  type="date"
                  required
                  value={form.date}
                  onChange={(e) => setForm({ ...form, date: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-sm outline-none focus:border-navy-900"
                />
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Description *</label>
              <textarea
                rows={3}
                required
                value={form.description}
                onChange={(e) => setForm({ ...form, description: e.target.value })}
                placeholder="Describe payee, bill month, or payment note"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-none focus:border-navy-900 resize-none"
              />
            </div>
          </form>
        </Modal>
      )}
      {showRecModal && (
        <Modal
          title="Add Recurring Expense Template"
          onClose={() => setShowRecModal(false)}
          size="sm"
          footer={
            <>
              <button
                type="button"
                onClick={() => setShowRecModal(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg"
              >
                Cancel
              </button>
              <button
                type="submit"
                form="rec-form"
                className="px-4 py-2 text-xs font-semibold text-white bg-navy-900 rounded-lg"
              >
                Save Template
              </button>
            </>
          }
        >
          <form
            id="rec-form"
            onSubmit={(e) => {
              e.preventDefault();
              const amt = Number(recForm.amount);
              if (!recForm.title.trim() || !amt || amt <= 0) return;
              const nextId = recurringExpenses.length > 0 ? Math.max(...recurringExpenses.map((r) => r.id)) + 1 : 9501;
              setRecurringExpenses((prev) => [
                ...prev,
                {
                  id: nextId,
                  title: recForm.title.trim(),
                  category: recForm.category,
                  amount: amt,
                  dayOfMonth: Math.max(1, Math.min(28, Number(recForm.dayOfMonth) || 1)),
                },
              ]);
              notify('Recurring bill template saved.', 'success');
              setShowRecModal(false);
            }}
            className="space-y-4 text-sm"
          >
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Bill Title *</label>
              <input
                type="text"
                required
                value={recForm.title}
                onChange={(e) => setRecForm({ ...recForm, title: e.target.value })}
                placeholder="e.g. Campus Building Rent"
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Category</label>
              <select
                value={recForm.category}
                onChange={(e) => setRecForm({ ...recForm, category: e.target.value })}
                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs bg-white"
              >
                {EXPENSE_CATEGORIES.map((c) => (
                  <option key={c} value={c}>{c}</option>
                ))}
              </select>
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Amount (Rs.) *</label>
                <input
                  type="number"
                  required
                  min={1}
                  value={recForm.amount}
                  onChange={(e) => setRecForm({ ...recForm, amount: e.target.value })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Day of Month</label>
                <input
                  type="number"
                  min={1}
                  max={28}
                  value={recForm.dayOfMonth}
                  onChange={(e) => setRecForm({ ...recForm, dayOfMonth: Number(e.target.value) })}
                  className="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono text-xs"
                />
              </div>
            </div>
          </form>
        </Modal>
      )}
    </div>
  );
};
