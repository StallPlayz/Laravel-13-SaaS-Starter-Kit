declare global {
    interface Window {
        snap?: {
            pay: (
                token: string,
                options?: {
                    onSuccess?: () => void;
                    onPending?: () => void;
                    onError?: () => void;
                    onClose?: () => void;
                },
            ) => void;
        };
    }
}

function injectSnapStyles(): void {
    if (
        typeof document === 'undefined' ||
        document.getElementById('snap-midtrans-style')
    ) {
        return;
    }

    const style = document.createElement('style');
    style.id = 'snap-midtrans-style';
    style.textContent = `
        @media (min-width: 768px) {
            #snap-midtrans {
                transform: scale(1.2) !important;
                transform-origin: center center !important;
            }
        }
        @media (min-width: 1024px) and (min-height: 750px) {
            #snap-midtrans {
                transform: scale(1.28) !important;
                transform-origin: center center !important;
            }
        }
        @media (min-width: 1280px) and (min-height: 850px) {
            #snap-midtrans {
                transform: scale(1.35) !important;
                transform-origin: center center !important;
            }
        }
    `;
    document.head.appendChild(style);
}

export function loadSnapScript(
    snapJsUrl: string,
    clientKey: string,
): Promise<void> {
    injectSnapStyles();

    return new Promise((resolve, reject) => {
        if (window.snap) {
            resolve();

            return;
        }

        const existingScript = document.querySelector(
            `script[src="${snapJsUrl}"]`,
        );

        if (existingScript) {
            existingScript.addEventListener('load', () => resolve());

            return;
        }

        const script = document.createElement('script');
        script.src = snapJsUrl;
        script.setAttribute('data-client-key', clientKey);
        script.async = true;
        script.onload = () => resolve();
        script.onerror = (err) => reject(err);
        document.head.appendChild(script);
    });
}
