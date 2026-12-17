import {readFileSync} from 'node:fs';

type Schema = {
    type?: string | string[];
    enum?: unknown[];
    required?: string[];
    properties?: Record<string, Schema>;
    items?: Schema;
    additionalProperties?: boolean;
    minLength?: number;
};

/** Папка со схемами: из окружения либо `docs/schemas/sidecar` репозитория. */
function schemasDirectory(): URL {
    const fromEnvironment = process.env['SCHEMAS_DIR'];

    return fromEnvironment === undefined ? new URL('../../../docs/schemas/sidecar/', import.meta.url) : new URL(`file://${fromEnvironment.replace(/\/?$/, '/')}`);
}

/** Читает определение схемы: `definition` — ключ внутри `definitions` (например, «request» или «POST /auth/start»), `part` — request/response. */
export function loadSchema(file: string, definition: string, part?: 'request' | 'response'): Schema {
    const document = JSON.parse(readFileSync(new URL(file, schemasDirectory()), 'utf8')) as {definitions: Record<string, Schema & Record<string, Schema>>};
    const entry = document.definitions[definition];
    if (entry === undefined) {
        throw new Error(`В ${file} нет определения ${definition}`);
    }
    const schema = part === undefined ? entry : entry[part];
    if (schema === undefined) {
        throw new Error(`В ${file}/${definition} нет части ${part}`);
    }

    return schema;
}

/** Сводит значение к имени типа JSON-схемы. */
function typeOf(value: unknown): string {
    if (value === null) {
        return 'null';
    }

    return Array.isArray(value) ? 'array' : typeof value;
}

/** Небольшая проверка значения по схеме: типы, enum, required, properties, items, additionalProperties, minLength. Возвращает список нарушений. */
export function violations(value: unknown, schema: Schema, path = '$'): string[] {
    const found: string[] = [];
    if (schema.type !== undefined) {
        const allowed = Array.isArray(schema.type) ? schema.type : [schema.type];
        if (!allowed.includes(typeOf(value))) {
            return [`${path}: тип ${typeOf(value)}, ожидалось ${allowed.join('|')}`];
        }
    }
    if (schema.enum !== undefined && !schema.enum.includes(value)) {
        found.push(`${path}: значение ${JSON.stringify(value)} вне перечня ${JSON.stringify(schema.enum)}`);
    }
    if (typeof value === 'string' && schema.minLength !== undefined && value.length < schema.minLength) {
        found.push(`${path}: строка короче ${schema.minLength}`);
    }
    if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
        const fields = value as Record<string, unknown>;
        for (const required of schema.required ?? []) {
            if (!(required in fields)) {
                found.push(`${path}: нет обязательного поля ${required}`);
            }
        }
        for (const [name, fieldValue] of Object.entries(fields)) {
            const fieldSchema = schema.properties?.[name];
            if (fieldSchema !== undefined) {
                found.push(...violations(fieldValue, fieldSchema, `${path}.${name}`));
            } else if (schema.additionalProperties === false) {
                found.push(`${path}: лишнее поле ${name}`);
            }
        }
    }
    if (Array.isArray(value) && schema.items !== undefined) {
        value.forEach((element, index) => found.push(...violations(element, schema.items as Schema, `${path}[${index}]`)));
    }

    return found;
}
