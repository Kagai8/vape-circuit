export interface SmsSegmentInfo {
    length: number;
    segments: number;
    encoding: 'GSM-7' | 'UCS-2';
}

const GSM_PATTERN =
    /^[A-Za-z0-9@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&'()*+,\-./:;<=>?¡ÄÖÑÜ§¿^{}[~\]|€\r\n]*$/u;

export function smsSegments(message: string): SmsSegmentInfo {
    const length = Array.from(message).length;

    if (length === 0) {
        return { length: 0, segments: 0, encoding: 'GSM-7' };
    }

    const gsm = GSM_PATTERN.test(message);
    const single = gsm ? 160 : 70;
    const multi = gsm ? 153 : 67;
    const segments = length <= single ? 1 : Math.ceil(length / multi);

    return { length, segments, encoding: gsm ? 'GSM-7' : 'UCS-2' };
}

export function normalizeSmsPhone(input: string): string | null {
    const value = input.trim();

    if (value === '') {
        return null;
    }

    if (value.startsWith('+')) {
        const digits = value.replace(/\D+/g, '');

        return /^[1-9]\d{9,14}$/.test(digits) ? `+${digits}` : null;
    }

    const digits = value.replace(/\D+/g, '');
    let normalized: string | null = null;

    if (digits.startsWith('254')) {
        normalized = `+${digits}`;
    } else if (digits.startsWith('0')) {
        normalized = `+254${digits.slice(1)}`;
    } else if (digits.length === 9) {
        normalized = `+254${digits}`;
    }

    if (normalized === null || !/^\+[1-9]\d{9,14}$/.test(normalized)) {
        return null;
    }

    return normalized;
}

export function parseManualRecipients(input: string): {
    valid: string[];
    invalid: string[];
} {
    const tokens = input
        .trim()
        .split(/[\s,;]+/)
        .filter(Boolean);
    const valid: string[] = [];
    const invalid: string[] = [];
    let buffer = '';

    for (const token of tokens) {
        buffer += token;
        const normalized = normalizeSmsPhone(buffer);

        if (normalized !== null) {
            if (!valid.includes(normalized)) {
                valid.push(normalized);
            }

            buffer = '';
            continue;
        }

        if (/[^0-9+]/.test(buffer)) {
            invalid.push(buffer);
            buffer = '';
        }
    }

    if (buffer !== '') {
        invalid.push(buffer);
    }

    return { valid, invalid };
}
