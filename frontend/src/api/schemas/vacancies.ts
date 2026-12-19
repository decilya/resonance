import { z } from 'zod';
import { pageOf } from './common';

export const evaluationStateSchema = z.enum(['passed', 'rejected', 'pending']);

export const vacancySummarySchema = z.object({
    id: z.string(),
    hhVacancyId: z.string(),
    title: z.string(),
    companyName: z.string(),
    salaryFrom: z.number().nullable(),
    salaryTo: z.number().nullable(),
    currency: z.string().nullable(),
    city: z.string().nullable(),
    url: z.string(),
    codeWord: z.string().nullable(),
    publishedAt: z.string(),
    evaluation: z.object({ state: evaluationStateSchema, reason: z.string().nullable(), aiScore: z.number().nullable() }),
});
export type VacancySummary = z.infer<typeof vacancySummarySchema>;

export const vacancyPageSchema = pageOf(vacancySummarySchema);
export type VacancyFilter = 'all' | 'passed' | 'rejected';

export const codeWordSchema = z.object({ codeWord: z.string().nullable() });

export const testLetterSchema = z.object({
    letterText: z.string(),
    provider: z.string(),
    tokensUsed: z.number().int(),
    violations: z.array(z.string()),
    valid: z.boolean(),
});
export type TestLetter = z.infer<typeof testLetterSchema>;
