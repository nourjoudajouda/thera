import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const script = await readFile(new URL('../../public/js/facility.js', import.meta.url), 'utf8');
const styles = await readFile(new URL('../../public/css/facility.css', import.meta.url), 'utf8');
const receptionStyles = await readFile(new URL('../../public/css/facility-reception.css', import.meta.url), 'utf8');

test('facility shell hides material icon ligatures until the icon font is ready', () => {
    assert.match(script, /document\.fonts\.load\('20px "Material Symbols Outlined"'\)/);
    assert.match(script, /material-symbols-ready/);
    assert.match(styles, /html:not\(\.material-symbols-ready\) \.material-symbols-outlined/);
    assert.match(styles, /font-family: 'Material Symbols Outlined'/);
});

test('reception page keeps the shell sidebar margin instead of forcing viewport width', () => {
    assert.match(receptionStyles, /\.facility-reception-page\s*\{[^}]*width: auto;/s);
    assert.doesNotMatch(receptionStyles, /\.facility-reception-page\s*\{[^}]*margin:\s*0 auto;/s);
});

test('reception summary keeps all five metrics in one row with the desktop sidebar open', () => {
    assert.match(receptionStyles, /@container reception-page \(max-width: 1090px\)\s*\{\s*\.fq-metrics\s*\{[^}]*grid-template-columns: repeat\(5, minmax\(0, 1fr\)\);/s);
    assert.match(receptionStyles, /@media \(max-width: 900px\)\s*\{\s*\.fq-metrics\s*\{[^}]*grid-template-columns: repeat\(3, minmax\(0, 1fr\)\);/s);
});
