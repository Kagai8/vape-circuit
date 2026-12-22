const statusMessages: Record<string, string> = {
    'verification-link-sent':
        'A fresh verification link is on its way to your inbox.',
    'passkey-registered': 'Passkey added to your account.',
    'passkey-deleted': 'Passkey removed from your account.',
};

export function resolveStatus(status?: string | null): string | null {
    if (!status) {
        return null;
    }

    return statusMessages[status] ?? status;
}
