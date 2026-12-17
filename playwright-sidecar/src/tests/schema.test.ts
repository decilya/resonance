import assert from 'node:assert/strict';
import {describe, it} from 'node:test';
import {loadSchema, violations} from './schema.js';

describe('проверка по схеме (сама проверяющая функция не должна пропускать нарушения)', () => {
    const response = loadSchema('send-reply.schema.json', 'response');

    it('находит отсутствующее обязательное поле, неверный тип и значение вне перечня', () => {
        assert.deepEqual(violations({}, response), ['$: нет обязательного поля status']);
        assert.equal(violations({status: 'sent', negotiationId: 5}, response).length, 1);
        assert.equal(violations({status: 'отлично'}, response).length, 1);
        assert.deepEqual(violations({status: 'sent', negotiationId: 'n-1'}, response), []);
    });

    it('в запросе отклика лишнее поле — нарушение', () => {
        const request = loadSchema('send-reply.schema.json', 'request');

        assert.equal(violations({storageState: 's', vacancyUrl: 'https://x', letterText: 'a', hhResumeId: null, лишнее: 1}, request).length, 1);
    });
});
