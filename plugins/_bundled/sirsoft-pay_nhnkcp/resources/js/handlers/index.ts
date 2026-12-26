import { requestPaymentHandler } from './requestPayment';
import { setPaymentMethodHandler } from './setPaymentMethod';
import { copyToClipboardHandler } from './copyToClipboard';
import { readPemFileHandler } from './readPemFile';

export const handlerMap: Record<string, (...args: unknown[]) => unknown> = {
    requestPayment: requestPaymentHandler,
    setPaymentMethod: setPaymentMethodHandler,
    copyToClipboard: copyToClipboardHandler,
    readPemFile: readPemFileHandler,
} as const;
