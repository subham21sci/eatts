export function formatDateTime(
    isoString: string | null | undefined,
    timeZone = 'Asia/Kolkata',
): string {
    if (!isoString) {
        return '—';
    }

    const date = new Date(isoString);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-IN', {
        timeZone,
        year: 'numeric',
        month: 'short',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: true,
    }).format(date);
}

export function formatTimeClock(date: Date, timeZone = 'Asia/Kolkata'): string {
    return new Intl.DateTimeFormat('en-IN', {
        timeZone,
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
    }).format(date);
}

export function formatDateOnly(dateString: string | null | undefined): string {
    if (!dateString) {
        return '—';
    }

    const [year, month, day] = dateString.split('-').map(Number);

    if (!year || !month || !day) {
        return dateString;
    }

    return new Intl.DateTimeFormat('en-IN', {
        timeZone: 'UTC',
        year: 'numeric',
        month: 'short',
        day: '2-digit',
    }).format(new Date(Date.UTC(year, month - 1, day)));
}

export function formatDuration(totalSeconds: number): string {
    const safeSeconds = Math.max(0, Math.floor(totalSeconds));
    const hours = Math.floor(safeSeconds / 3600);
    const minutes = Math.floor((safeSeconds % 3600) / 60);
    const seconds = safeSeconds % 60;

    return [hours, minutes, seconds]
        .map((unit) => String(unit).padStart(2, '0'))
        .join(':');
}

