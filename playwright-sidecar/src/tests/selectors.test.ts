import assert from 'node:assert/strict';
import {describe, it} from 'node:test';
import {loadSelectors} from '../hh/selectors.js';

/** Все пути до строковых значений: «login.contactInput» и т. п. */
function leafPaths(value: unknown, prefix = ''): string[] {
    if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
        return Object.entries(value).flatMap(([key, child]) => leafPaths(child, prefix === '' ? key : `${prefix}.${key}`));
    }

    return [prefix];
}

describe('selectors.json', () => {
    it('в настоящем наборе и в наборе заглушки одинаковые ключи, все адреса непустые', () => {
        const hh = loadSelectors('hh');
        const stub = loadSelectors('stub');

        assert.deepEqual(leafPaths(hh).sort(), leafPaths(stub).sort());
        for (const profile of [hh, stub]) {
            for (const section of ['captcha', 'loggedIn'] as const) {
                assert.notEqual(profile[section], '');
            }
            assert.notEqual(profile.login.contactInput, '');
            assert.notEqual(profile.reply.submitButton, '');
        }
    });

    it('настоящий набор честно помечен непроверенным, набор заглушки — проверяемым', () => {
        assert.equal(loadSelectors('hh').verified, false);
        assert.equal(loadSelectors('stub').verified, true);
    });
});
