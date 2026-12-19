import { z } from 'zod';

/** Форма ошибки API: {error: {code, message}}. */
export const apiErrorBodySchema = z.object({
    error: z.object({ code: z.string(), message: z.string() }),
});

export const pageOf = <Item extends z.ZodTypeAny>(item: Item) =>
    z.object({
        items: z.array(item),
        page: z.number().int(),
        perPage: z.number().int(),
        total: z.number().int(),
        totalPages: z.number().int(),
    });

export const statusSchema = z.object({ status: z.string() });
