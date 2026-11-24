import type { RequestPayload } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

type Method = 'post' | 'put' | 'patch' | 'delete';

interface RunOptions {
    data?: RequestPayload;
    /** Identifies which button is busy, e.g. `confirm-12`. Defaults to the URL. */
    key?: string;
    /** Shown in a confirm() dialog first; the action is skipped if declined. */
    confirm?: string;
    /** Send as multipart, for file uploads. */
    forceFormData?: boolean;
    onSuccess?: () => void;
}

/**
 * Guards one-click server actions: a second click while a request is in
 * flight is ignored, and buttons can show which action is busy.
 */
export function useAction() {
    const processing = ref(false);
    const pendingKey = ref<string | null>(null);

    function run(method: Method, url: string, options: RunOptions = {}): boolean {
        if (processing.value) {
            return false;
        }

        if (options.confirm !== undefined && !window.confirm(options.confirm)) {
            return false;
        }

        processing.value = true;
        pendingKey.value = options.key ?? url;

        router.visit(url, {
            method,
            data: options.data ?? {},
            preserveScroll: true,
            forceFormData: options.forceFormData ?? false,
            onSuccess: () => options.onSuccess?.(),
            onFinish: () => {
                processing.value = false;
                pendingKey.value = null;
            },
        });

        return true;
    }

    const isPending = (key: string): boolean => pendingKey.value === key;

    return { processing, pendingKey, run, isPending };
}
