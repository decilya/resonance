import { z } from 'zod';
import { pageOf } from './common';

export const replyStatusSchema = z.enum(['queued', 'sent', 'invitation', 'writing', 'rejected', 'error', 'limit', 'duplicate']);
export type ReplyStatus = z.infer<typeof replyStatusSchema>;

export const replyItemSchema = z.object({
    id: z.string(),
    vacancyTitle: z.string(),
    companyName: z.string(),
    salaryFrom: z.number().nullable(),
    salaryTo: z.number().nullable(),
    status: replyStatusSchema,
    sentAt: z.string().nullable(),
});
export type ReplyItem = z.infer<typeof replyItemSchema>;

export const replyPageSchema = pageOf(replyItemSchema);
export type ReplyTab = 'all' | 'invitation' | 'writing' | 'rejected';

export const messagesSchema = z.object({
    messages: z.array(
        z.object({
            id: z.string(),
            fromType: z.string(),
            text: z.string(),
            messageType: z.string(),
            receivedAt: z.string(),
        }),
    ),
});
