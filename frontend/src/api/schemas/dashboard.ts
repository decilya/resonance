import { z } from 'zod';

export const statsSchema = z.object({
    sentToday: z.number().int(),
    rejectedByRulesToday: z.number().int(),
    rejectedByModelToday: z.number().int(),
    invitationsToday: z.number().int(),
    sentLast24Hours: z.number().int(),
    remainingToLimit: z.number().int(),
    totalSent: z.number().int(),
    totalInvitations: z.number().int(),
    invitationRatePercent: z.number(),
});
export type Stats = z.infer<typeof statsSchema>;

export const chartSchema = z.object({
    points: z.array(z.object({ date: z.string(), sent: z.number().int(), invitations: z.number().int() })),
});
export type Chart = z.infer<typeof chartSchema>;

export const filterStatsSchema = z.object({
    entries: z.array(z.object({ reason: z.string(), count: z.number().int() })),
    totalRejected: z.number().int(),
});
export type FilterStats = z.infer<typeof filterStatsSchema>;
