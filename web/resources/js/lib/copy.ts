/** Copies words. Some browsers inside other apps do not allow the new way, so there is an old way, and at the end a box to copy from by hand. */
export async function copyText(text: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(text);
        return;
    } catch {
        const box = document.createElement('textarea');
        box.value = text;
        box.setAttribute('readonly', '');
        box.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
        // Inside an open window only its own parts can be chosen.
        (document.querySelector('dialog[open]') ?? document.body).append(box);
        box.select();
        const done = document.execCommand('copy');
        box.remove();
        if (!done) window.prompt('Copy this:', text);
    }
}
