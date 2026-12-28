@php
    $calUid = $calUid ?? 'lrc_' . substr(md5($formAction ?? 'leave'), 0, 6);
    $leaveBalanceMap = $leaveBalanceMap ?? [];
    $oldLeaveType = old('leave_type_id', $leaveTypes->first()?->id ?? '');
    $oldStart = old('start_date', now()->toDateString());
    $oldEnd = old('end_date', now()->toDateString());
    $oldHalfDay = old('is_half_day') ? true : false;
    $maxRangeDays = \App\Services\Hr\HrOperationsService::MAX_LEAVE_RANGE_DAYS;
@endphp

<style>
    .lrc-wrap { display: flex; flex-direction: column; gap: 12px; }
    .lrc-bal-strip {
        display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px;
        padding: 10px 12px; border-radius: 10px; background: #f8fafc; border: 1px solid #e2e8f0; font-size: 12.5px;
    }
    .lrc-bal-nums { display: flex; gap: 12px; flex-wrap: wrap; color: #334155; }
    .lrc-bal-nums strong { color: #0f172a; }
    .lrc-status-pill {
        display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px;
        font-size: 11.5px; font-weight: 700;
    }
    .lrc-status-pill.ok { background: #d1fae5; color: #065f46; }
    .lrc-status-pill.err { background: #fee2e2; color: #991b1b; }
    .lrc-status-pill.warn { background: #fef3c7; color: #92400e; }

    .lrc-cal {
        border: 1px solid #e2e8f0; border-radius: 12px; background: #ffffff; padding: 12px;
        user-select: none;
    }
    .lrc-cal-head {
        display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px;
    }
    .lrc-cal-title { font-weight: 700; font-size: 14px; color: #0f172a; }
    .lrc-cal-nav { display: flex; gap: 6px; align-items: center; }
    .lrc-nav-btn {
        border: 1px solid #cbd5e1; background: #fff; color: #334155; border-radius: 7px;
        padding: 4px 9px; font-size: 12px; font-weight: 600; cursor: pointer;
        transition: border-color 140ms ease, background-color 140ms ease, color 140ms ease;
    }
    .lrc-nav-btn:hover { border-color: #059669; background: #ecfdf5; color: #065f46; }

    .lrc-dow-row, .lrc-days-grid {
        display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 3px;
    }
    .lrc-dow {
        text-align: center; font-size: 11px; font-weight: 700; color: #64748b; padding: 4px 0;
    }
    .lrc-day {
        position: relative; height: 34px; border: 1px solid transparent; border-radius: 8px;
        background: transparent; color: #0f172a; font-size: 12.5px; font-weight: 600;
        cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
        transition: background-color 120ms ease, color 120ms ease, transform 120ms ease, border-color 120ms ease;
    }
    .lrc-day:hover:not(:disabled) {
        background: #ecfdf5; border-color: #6ee7b7; color: #065f46; transform: scale(1.04);
    }
    .lrc-day.is-today { border-color: #94a3b8; }
    .lrc-day.in-range { background: #d1fae5; color: #065f46; border-radius: 5px; }
    .lrc-day.in-preview { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
    .lrc-day.is-start, .lrc-day.is-end {
        background: #059669 !important; color: #ffffff !important; border-color: #047857 !important;
        box-shadow: 0 3px 10px -4px rgba(5, 150, 105, 0.55);
    }
    .lrc-day:disabled {
        color: #cbd5e1; cursor: not-allowed; background: #f8fafc;
    }
    .lrc-day-empty { height: 34px; }

    .lrc-summary-bar {
        display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px;
        padding: 9px 12px; border-radius: 9px; background: #f0fdf4; border: 1px solid #bbf7d0; font-size: 12.5px;
    }
    .lrc-summary-bar.is-invalid { background: #fef2f2; border-color: #fecaca; }
    .lrc-summary-dates { font-weight: 700; color: #0f172a; }
    .lrc-hint { font-size: 11.5px; color: #64748b; }
    .lrc-halfday-row {
        display: flex; align-items: center; gap: 8px; font-size: 12.5px; color: #334155; font-weight: 600;
    }
</style>

<form method="POST" action="{{ $formAction }}" class="lrc-wrap" id="{{ $calUid }}_form">
    @csrf

    <label style="display: grid; gap: 5px; font-size: 12.5px; font-weight: 600;">
        Leave Type
        <select class="select" name="leave_type_id" id="{{ $calUid }}_type" required>
            @foreach ($leaveTypes as $lt)
                @php
                    $info = $leaveBalanceMap[$lt->id] ?? ['available' => (float) $lt->annual_quota, 'allocated' => (float) $lt->annual_quota];
                @endphp
                <option value="{{ $lt->id }}" {{ $oldLeaveType === $lt->id ? 'selected' : '' }}>
                    {{ $lt->name }} ({{ $lt->code }}) — {{ $info['available'] }}d available / {{ $info['allocated'] }}d
                </option>
            @endforeach
        </select>
    </label>

    <!-- Live Balance Strip -->
    <div class="lrc-bal-strip" id="{{ $calUid }}_bal_strip">
        <div class="lrc-bal-nums" id="{{ $calUid }}_bal_nums"></div>
        <span class="lrc-status-pill ok" id="{{ $calUid }}_status_pill">Ready</span>
    </div>

    <!-- Interactive Range Calendar -->
    <div class="lrc-cal" id="{{ $calUid }}_cal">
        <div class="lrc-cal-head">
            <div class="lrc-cal-nav">
                <button type="button" class="lrc-nav-btn" id="{{ $calUid }}_prev" aria-label="Previous month">&larr;</button>
                <span class="lrc-cal-title" id="{{ $calUid }}_month_lbl">Month Year</span>
                <button type="button" class="lrc-nav-btn" id="{{ $calUid }}_next" aria-label="Next month">&rarr;</button>
            </div>
            <div class="lrc-cal-nav">
                <button type="button" class="lrc-nav-btn" id="{{ $calUid }}_today">Today (1d)</button>
                <button type="button" class="lrc-nav-btn" id="{{ $calUid }}_clear">Clear</button>
            </div>
        </div>
        <div class="lrc-dow-row">
            <div class="lrc-dow">Mo</div>
            <div class="lrc-dow">Tu</div>
            <div class="lrc-dow">We</div>
            <div class="lrc-dow">Th</div>
            <div class="lrc-dow">Fr</div>
            <div class="lrc-dow">Sa</div>
            <div class="lrc-dow">Su</div>
        </div>
        <div class="lrc-days-grid" id="{{ $calUid }}_grid"></div>
        <div class="lrc-hint" style="margin-top: 8px;">
            Click a date for 1-day leave, or click a start date and then an end date for a multi-day range (1–{{ $maxRangeDays }} days, within your available leave balance).
        </div>
    </div>

    <!-- Hidden authoritative date inputs submitted to backend -->
    <input type="hidden" name="start_date" id="{{ $calUid }}_start" value="{{ $oldStart }}" required>
    <input type="hidden" name="end_date" id="{{ $calUid }}_end" value="{{ $oldEnd }}" required>

    <!-- Selected Range & Days Readout -->
    <div class="lrc-summary-bar" id="{{ $calUid }}_summary">
        <div>
            <div class="lrc-summary-dates" id="{{ $calUid }}_range_text">{{ $oldStart }}</div>
            <div class="lrc-hint" id="{{ $calUid }}_days_hint">1 day selected</div>
        </div>
        <strong id="{{ $calUid }}_days_badge" style="font-size: 14px; color: #065f46;">1 day</strong>
    </div>

    <label class="lrc-halfday-row" id="{{ $calUid }}_halfday_wrap">
        <input type="checkbox" name="is_half_day" id="{{ $calUid }}_halfday" value="1" {{ $oldHalfDay ? 'checked' : '' }} style="width: auto; accent-color: #059669;">
        Half-day leave (0.5 day — single date only)
    </label>

    <label style="display: grid; gap: 5px; font-size: 12.5px; font-weight: 600;">
        Reason
        <textarea name="reason" rows="2" placeholder="Briefly describe the reason for leave..." required>{{ old('reason') }}</textarea>
    </label>

    <button type="submit" class="btn btn-primary" id="{{ $calUid }}_submit" style="margin: 0;">
        Submit Leave Request
    </button>
</form>

<script>
(function () {
    const uid = @json($calUid);
    const balanceMap = @json($leaveBalanceMap);
    const maxCapDays = {{ (int) $maxRangeDays }};

    const typeEl = document.getElementById(uid + '_type');
    const startInput = document.getElementById(uid + '_start');
    const endInput = document.getElementById(uid + '_end');
    const halfEl = document.getElementById(uid + '_halfday');
    const halfWrap = document.getElementById(uid + '_halfday_wrap');
    const gridEl = document.getElementById(uid + '_grid');
    const monthLbl = document.getElementById(uid + '_month_lbl');
    const balNums = document.getElementById(uid + '_bal_nums');
    const statusPill = document.getElementById(uid + '_status_pill');
    const summaryBar = document.getElementById(uid + '_summary');
    const rangeText = document.getElementById(uid + '_range_text');
    const daysHint = document.getElementById(uid + '_days_hint');
    const daysBadge = document.getElementById(uid + '_days_badge');
    const submitBtn = document.getElementById(uid + '_submit');

    const pad = (n) => String(n).padStart(2, '0');
    const toIso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const parseIso = (s) => {
        if (!s) return null;
        const [y, m, d] = s.split('-').map(Number);
        return new Date(y, (m || 1) - 1, d || 1);
    };
    const diffDays = (aIso, bIso) => {
        const a = parseIso(aIso);
        const b = parseIso(bIso);
        if (!a || !b) return 0;
        return Math.round((b.getTime() - a.getTime()) / 86400000) + 1;
    };
    const fmtHuman = (iso) => {
        const d = parseIso(iso);
        if (!d) return '';
        return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
    };

    const todayIso = toIso(new Date());
    let startIso = startInput.value || todayIso;
    let endIso = endInput.value || startIso;
    let pickingEnd = false;
    let hoverIso = null;

    const initDate = parseIso(startIso) || new Date();
    let viewYear = initDate.getFullYear();
    let viewMonth = initDate.getMonth();

    const currentBalance = () => {
        const id = typeEl?.value;
        return balanceMap[id] || { name: 'Leave', available: 0, allocated: 0, used: 0, pending: 0 };
    };

    const effectiveMaxDays = () => {
        const avail = Math.floor(Number(currentBalance().available || 0));
        return Math.max(0, Math.min(maxCapDays, avail));
    };

    const updateSummaryAndValidation = () => {
        const bal = currentBalance();
        const avail = Number(bal.available || 0);
        const maxAllowed = Math.min(maxCapDays, avail);

        balNums.innerHTML =
            `<span><strong>${bal.name}</strong></span>` +
            `<span>Available: <strong>${avail}d</strong></span>` +
            `<span>Used: <strong>${bal.used}d</strong></span>` +
            (bal.pending > 0 ? `<span>Pending: <strong>${bal.pending}d</strong></span>` : '') +
            `<span>Max Range: <strong>1–${Math.min(maxCapDays, Math.max(1, Math.floor(avail)))}d</strong></span>`;

        startInput.value = startIso || '';
        endInput.value = endIso || startIso || '';

        if (!startIso) {
            rangeText.textContent = 'No dates selected';
            daysHint.textContent = 'Click a start date on the calendar';
            daysBadge.textContent = '0 days';
            statusPill.textContent = 'Select dates';
            statusPill.className = 'lrc-status-pill warn';
            summaryBar.classList.add('is-invalid');
            submitBtn.disabled = true;
            return;
        }

        const rawDays = diffDays(startIso, endIso || startIso);
        const isSingle = rawDays === 1;
        if (!isSingle && halfEl.checked) {
            halfEl.checked = false;
        }
        halfEl.disabled = !isSingle;
        halfWrap.style.opacity = isSingle ? '1' : '0.55';

        const requestedDays = (isSingle && halfEl.checked) ? 0.5 : rawDays;
        rangeText.textContent = isSingle
            ? `${fmtHuman(startIso)} (Single Day)`
            : `${fmtHuman(startIso)} → ${fmtHuman(endIso)}`;
        daysBadge.textContent = requestedDays === 1 ? '1 day' : `${requestedDays} days`;

        let err = '';
        if (rawDays > maxCapDays) {
            err = `Maximum ${maxCapDays} days allowed per application (selected ${rawDays}d)`;
        } else if (avail <= 0) {
            err = `No ${bal.name} balance remaining`;
        } else if (requestedDays > avail) {
            err = `Exceeds available ${bal.name} balance (${avail}d available)`;
        }

        if (err) {
            statusPill.textContent = err;
            statusPill.className = 'lrc-status-pill err';
            daysHint.textContent = err;
            summaryBar.classList.add('is-invalid');
            submitBtn.disabled = true;
        } else {
            const after = Math.max(0, Math.round((avail - requestedDays) * 10) / 10);
            statusPill.textContent = `Within balance (${after}d left after)`;
            statusPill.className = 'lrc-status-pill ok';
            daysHint.textContent = pickingEnd
                ? 'Click an end date to extend range, or submit for 1 day'
                : `Valid leave range · ${after}d will remain in ${bal.name}`;
            summaryBar.classList.remove('is-invalid');
            submitBtn.disabled = false;
        }
    };

    const renderCalendar = () => {
        const firstDay = new Date(viewYear, viewMonth, 1);
        const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
        // Monday-first offset (0=Mon .. 6=Sun)
        const startOffset = (firstDay.getDay() + 6) % 7;

        monthLbl.textContent = firstDay.toLocaleDateString('en-IN', { month: 'long', year: 'numeric' });
        gridEl.innerHTML = '';

        for (let i = 0; i < startOffset; i++) {
            const empty = document.createElement('div');
            empty.className = 'lrc-day-empty';
            gridEl.appendChild(empty);
        }

        const maxD = effectiveMaxDays();
        const balAvail = Number(currentBalance().available || 0);

        for (let day = 1; day <= daysInMonth; day++) {
            const iso = `${viewYear}-${pad(viewMonth + 1)}-${pad(day)}`;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'lrc-day';
            btn.textContent = String(day);
            btn.dataset.iso = iso;

            if (iso === todayIso) btn.classList.add('is-today');

            // When picking end date, visually disable dates beyond min(45, availableBalance) days after startIso
            let outOfRange = false;
            if (pickingEnd && startIso && iso >= startIso) {
                const span = diffDays(startIso, iso);
                if (span > maxCapDays || (span > 1 && span > maxD) || (span === 1 && balAvail < 0.5)) {
                    outOfRange = true;
                }
            }
            if (outOfRange) {
                btn.disabled = true;
                btn.title = `Exceeds allowed limit (1–${Math.min(maxCapDays, Math.max(1, maxD))} days)`;
            }

            if (startIso && iso === startIso) btn.classList.add('is-start');
            if (endIso && iso === endIso) btn.classList.add('is-end');
            if (startIso && endIso && iso > startIso && iso < endIso) {
                btn.classList.add('in-range');
            } else if (pickingEnd && startIso && hoverIso && hoverIso >= startIso && iso > startIso && iso <= hoverIso && !outOfRange) {
                btn.classList.add('in-preview');
            }

            btn.addEventListener('mouseenter', () => {
                if (!pickingEnd || btn.disabled) return;
                hoverIso = iso;
                renderCalendar();
            });

            btn.addEventListener('click', () => {
                if (btn.disabled) return;
                if (!pickingEnd || !startIso || iso < startIso) {
                    startIso = iso;
                    endIso = iso;
                    pickingEnd = true;
                    hoverIso = null;
                } else {
                    endIso = iso;
                    pickingEnd = false;
                    hoverIso = null;
                }
                updateSummaryAndValidation();
                renderCalendar();
            });

            gridEl.appendChild(btn);
        }
    };

    document.getElementById(uid + '_prev')?.addEventListener('click', () => {
        viewMonth--;
        if (viewMonth < 0) { viewMonth = 11; viewYear--; }
        renderCalendar();
    });
    document.getElementById(uid + '_next')?.addEventListener('click', () => {
        viewMonth++;
        if (viewMonth > 11) { viewMonth = 0; viewYear++; }
        renderCalendar();
    });
    document.getElementById(uid + '_today')?.addEventListener('click', () => {
        const now = new Date();
        viewYear = now.getFullYear();
        viewMonth = now.getMonth();
        startIso = todayIso;
        endIso = todayIso;
        pickingEnd = false;
        hoverIso = null;
        updateSummaryAndValidation();
        renderCalendar();
    });
    document.getElementById(uid + '_clear')?.addEventListener('click', () => {
        startIso = '';
        endIso = '';
        pickingEnd = false;
        hoverIso = null;
        updateSummaryAndValidation();
        renderCalendar();
    });

    typeEl?.addEventListener('change', () => {
        updateSummaryAndValidation();
        renderCalendar();
    });
    halfEl?.addEventListener('change', updateSummaryAndValidation);

    updateSummaryAndValidation();
    renderCalendar();
})();
</script>
