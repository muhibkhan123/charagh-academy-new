import React, { useMemo, useState } from 'react';
import { Download, Search, Trash2 } from 'lucide-react';
import { AuditLog, ConfirmOptions, LogType } from '../types';
import { downloadCSV, todayISO } from '../utils/helpers';
import { EmptyState } from './UI';

export const LogsTab: React.FC<{
  logs: AuditLog[];
  onClearLogs: () => void;
  notify: (text: string, type?: 'success' | 'error' | 'warning' | 'info') => void;
  confirmAction: (opts: ConfirmOptions) => void;
}> = ({ logs, onClearLogs, notify, confirmAction }) => {
  const [search, setSearch] = useState('');
  const [typeFilter, setTypeFilter] = useState<'all' | LogType>('all');

  const filtered = useMemo(() => {
    const term = search.trim().toLowerCase();
    return logs.filter((l) => {
      const matchType = typeFilter === 'all' || l.type === typeFilter;
      const matchSearch =
        !term ||
        l.action.toLowerCase().includes(term) ||
        l.user.toLowerCase().includes(term) ||
        l.time.toLowerCase().includes(term);
      return matchType && matchSearch;
    });
  }, [logs, search, typeFilter]);

  const exportCsv = () => {
    downloadCSV(
      `TCA_Audit_Logs_${todayISO()}.csv`,
      ['Timestamp', 'Actor', 'Type', 'Action'],
      filtered.map((l) => [l.time, l.user, l.type, l.action])
    );
    notify('Audit logs CSV downloaded.', 'success');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-slate-900 tracking-tight">Audit Trails</h2>
          <p className="text-sm text-slate-500 mt-0.5">
            Chronological record of system logins, edits, collections, and configuration changes.
          </p>
        </div>
        <div className="flex items-center gap-2 shrink-0">
          <button
            type="button"
            onClick={exportCsv}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50"
          >
            <Download size={14} /> Export CSV
          </button>
          <button
            type="button"
            onClick={() =>
              confirmAction({
                title: 'Clear audit logs?',
                message: 'Remove all historical audit log entries from local storage?',
                confirmLabel: 'Clear Logs',
                danger: true,
                onConfirm: onClearLogs,
              })
            }
            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 border border-rose-200 rounded-lg hover:bg-rose-100"
          >
            <Trash2 size={14} /> Clear
          </button>
        </div>
      </div>

      <div className="bg-white border border-slate-200 rounded-xl p-4 flex flex-col sm:flex-row gap-3">
        <div className="relative flex-1">
          <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Filter by action description or actor..."
            className="w-full pl-9 pr-3 py-2 border border-slate-300 rounded-lg text-sm bg-slate-50/70 outline-none focus:bg-white focus:border-navy-900"
          />
        </div>
        <select
          value={typeFilter}
          onChange={(e) => setTypeFilter(e.target.value as 'all' | LogType)}
          className="px-3 py-2 border border-slate-300 rounded-lg text-sm bg-white outline-none"
        >
          <option value="all">All Event Types</option>
          <option value="info">Info</option>
          <option value="success">Success</option>
          <option value="warning">Warning</option>
          <option value="error">Deletion / Alert</option>
        </select>
      </div>

      <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
        {filtered.length === 0 ? (
          <EmptyState title="No log entries found" description="Try broadening your filter criteria." />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead className="bg-slate-50 border-b border-slate-200 text-xs text-slate-500">
                <tr>
                  <th className="py-3 px-5 font-semibold">Timestamp</th>
                  <th className="py-3 px-4 font-semibold">Actor</th>
                  <th className="py-3 px-4 font-semibold">Type</th>
                  <th className="py-3 px-5 font-semibold w-full">Action</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 tabular-nums">
                {filtered.map((l) => {
                  const typeColor =
                    l.type === 'error'
                      ? 'text-rose-700'
                      : l.type === 'warning'
                        ? 'text-amber-700'
                        : l.type === 'success'
                          ? 'text-emerald-700'
                          : 'text-slate-600';
                  return (
                    <tr key={l.id} className="hover:bg-slate-50/70">
                      <td className="py-2.5 px-5 font-mono text-xs text-slate-500">{l.time}</td>
                      <td className="py-2.5 px-4 font-mono text-xs font-semibold text-slate-800">@{l.user || 'System'}</td>
                      <td className={`py-2.5 px-4 text-xs font-semibold capitalize ${typeColor}`}>{l.type}</td>
                      <td className="py-2.5 px-5 text-xs text-slate-700 whitespace-normal">{l.action}</td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
};
