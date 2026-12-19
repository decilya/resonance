import { z } from 'zod';

export const agentStatusSchema = z.object({
    running: z.boolean(),
    lastCycleAt: z.string().nullable(),
    sentToday: z.number().int(),
    consumerLags: z.array(z.object({ group: z.string(), lag: z.number().int() })),
    deadLetters: z.array(z.object({ topic: z.string(), count: z.number().int() })),
    heartbeats: z.array(z.object({ processName: z.string(), lastBeatAt: z.string(), stale: z.boolean() })),
    outboxBacklog: z.number().int(),
    parkedOutboxEvents: z.number().int(),
    sendingPaused: z.boolean(),
    sendingPauseReason: z.string().nullable(),
    alerts: z.array(z.string()),
});
export type AgentStatus = z.infer<typeof agentStatusSchema>;

export const agentSwitchSchema = z.object({ running: z.boolean() }).passthrough();
