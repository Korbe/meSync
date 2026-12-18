/**
 * Copy text to the clipboard. The Clipboard API only exists on HTTPS / localhost: on plain
 * HTTP (e.g. http://mesync.test) fall back to a hidden textarea and execCommand('copy').
 */
export const copyToClipboard = async (text) => {
    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch {
            // e.g. no permission: try the old way
        }
    }

    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.top = '-1000px';
    document.body.appendChild(textarea);
    textarea.select();

    let copied = false;
    try {
        copied = document.execCommand('copy');
    } catch {
        copied = false;
    }

    textarea.remove();

    return copied;
};
