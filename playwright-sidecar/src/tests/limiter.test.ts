import assert from 'node:assert/strict';
import {describe, it} from 'node:test';
import {ContextLimiter} from '../limiter.js';

describe('ContextLimiter', () => {
    it('не пускает больше двух окружений одновременно и не теряет очередь', async () => {
        const limiter = new ContextLimiter(2);
        let running = 0;
        let maxRunning = 0;
        const finished: number[] = [];

        const work = (id: number) => limiter.run(async () => {
            running += 1;
            maxRunning = Math.max(maxRunning, running);
            await new Promise((resolve) => setTimeout(resolve, 20));
            running -= 1;
            finished.push(id);
        });
        await Promise.all([1, 2, 3, 4, 5].map(work));

        assert.equal(maxRunning, 2);
        assert.deepEqual([...finished].sort(), [1, 2, 3, 4, 5]);
        assert.equal(limiter.activeCount, 0);
    });

    it('освобождает место, когда работа упала', async () => {
        const limiter = new ContextLimiter(1);

        await assert.rejects(limiter.run(async () => { throw new Error('сбой'); }), /сбой/);
        const value = await limiter.run(async () => 'ok');

        assert.equal(value, 'ok');
        assert.equal(limiter.activeCount, 0);
    });
});
