import { useRef } from 'react';
import { useMutation, type UseMutationOptions } from '@tanstack/react-query';

/** A change is sent once, however often somebody presses: a second press can come before the button is drawn as busy. */
export function useSend<Result, Sent = void>(options: UseMutationOptions<Result, unknown, Sent>) {
    const busy = useRef(false);
    const send = useMutation<Result, unknown, Sent>({
        ...options,
        onSettled: (...all) => {
            busy.current = false;
            return options.onSettled?.(...all);
        },
    });
    const mutate = (sent: Sent) => {
        if (busy.current) return;
        busy.current = true;
        send.mutate(sent);
    };
    return { ...send, mutate };
}
