export type SchoolTheme = {
    brand: string | null;
    accent: string | null;
    css: string;
} | null;

/**
 * Swap the school's colours in when moving between pages (the first page
 * gets them from the server in <style id="school-theme">).
 */
export function applySchoolTheme(theme: SchoolTheme | undefined): void {
    let style = document.getElementById('school-theme');

    if (!style) {
        style = document.createElement('style');
        style.id = 'school-theme';
        document.head.appendChild(style);
    }

    const css = theme?.css ?? '';

    if (style.textContent !== css) {
        style.textContent = css;
    }
}
