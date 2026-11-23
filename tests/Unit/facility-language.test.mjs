import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/facility-translations.js', import.meta.url), 'utf8');

test('facility translations include the shared navigation and operational actions', () => {
    const context = { window: {} };
    vm.runInNewContext(source, context);
    const translations = context.window.facilityTranslations;

    assert.equal(translations['الرئيسية'], 'Dashboard');
    assert.equal(translations['الاستقبال والانتظار'], 'Reception & waiting');
    assert.equal(translations['التحصيل والمستحقات'], 'Collections & balances');
    assert.equal(translations['سجل النشاط'], 'Activity log');
    assert.equal(translations['عرض'], 'View');
});
