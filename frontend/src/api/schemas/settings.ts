import { z } from 'zod';

export const filterSettingsSchema = z.object({
    minSalary: z.number().nullable(),
    minSalaryCurrency: z.string(),
    allowUnspecifiedSalary: z.boolean(),
    cities: z.array(z.string()),
    workFormats: z.array(z.string()),
    employmentTypes: z.array(z.string()),
    stopWords: z.array(z.string()),
    excludedCompanies: z.array(z.string()),
    aiFilterEnabled: z.boolean(),
    aiFilterPrompt: z.string(),
});
export type FilterSettings = z.infer<typeof filterSettingsSchema>;

export const letterSettingsSchema = z.object({
    systemPrompt: z.string(),
    aiInstructions: z.string(),
    tone: z.enum(['business_natural', 'friendly', 'formal']),
    contacts: z.string(),
    llmModel: z.string(),
    defaultSystemPrompt: z.string(),
});
export type LetterSettings = z.infer<typeof letterSettingsSchema>;

export const pacingSettingsSchema = z.object({
    minGapSeconds: z.number().int(),
    maxGapSeconds: z.number().int(),
    nightPauseEnabled: z.boolean(),
});
export type PacingSettings = z.infer<typeof pacingSettingsSchema>;

export const searchQuerySchema = z.object({ id: z.string(), queryText: z.string() });
export const searchQueriesSchema = z.object({ items: z.array(searchQuerySchema) });

export const resumeSchema = z.object({
    id: z.string(),
    hhResumeId: z.string().nullable(),
    title: z.string(),
    text: z.string(),
    isActive: z.boolean(),
});
export type Resume = z.infer<typeof resumeSchema>;
export const resumesSchema = z.object({ items: z.array(resumeSchema) });

export const providersSchema = z.object({
    items: z.array(z.object({ name: z.string(), isPaid: z.boolean(), circuitOpen: z.boolean() })),
});

export const resumeSavedSchema = resumeSchema.omit({ hhResumeId: true });
