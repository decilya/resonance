import { z } from 'zod';

export const hhStatusSchema = z.object({
    connected: z.boolean(),
    contactType: z.string().nullable(),
    connectionMethod: z.string().nullable(),
    expiresAt: z.string().nullable(),
});
export type HhStatus = z.infer<typeof hhStatusSchema>;

export const connectResultSchema = z.object({
    status: z.enum(['code_sent', 'connected', 'code_required']),
    expiresAt: z.string().nullable().optional(),
});
export type ConnectResult = z.infer<typeof connectResultSchema>;

export type ContactType = 'phone' | 'email';
