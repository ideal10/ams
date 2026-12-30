import { expect, test } from "@playwright/test";
import { fetchFile, fileNameFrom } from "../../resources/js/shared/http/fetchFile";

/**
 * What a download of AMS does with each answer. It needs no page:
 * `npx playwright test fetch-file --no-deps --project=desktop`.
 */
const realFetch = globalThis.fetch;

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.name !== "desktop", "The same in every viewport.");
});

test.afterEach(() => {
    globalThis.fetch = realFetch;
});

function answerWith(body: string, status: number, headers: Record<string, string> = {}): void {
    globalThis.fetch = async () => new Response(body, { status, headers });
}

test("a file comes with the name the server gives it", async () => {
    answerWith("excel", 200, { "Content-Disposition": "attachment; filename=plantilla_trd.xlsx" });
    const { blob, name } = await fetchFile("/template");
    expect([await blob.text(), name]).toEqual(["excel", "plantilla_trd.xlsx"]);

    expect(fileNameFrom('attachment; filename="plan 2026.xlsx"')).toBe("plan 2026.xlsx");
    expect(fileNameFrom("attachment; filename=auditoria.xlsx; filename*=utf-8''auditor%C3%ADa.xlsx")).toBe("auditoría.xlsx");
    expect(fileNameFrom("attachment; filename=a.xlsx; filename*=utf-8''%E0%A4%A")).toBe("a.xlsx");
    expect(fileNameFrom(null)).toBe("");
});

test("a page, such as the login, is never taken for the file", async () => {
    answerWith("<html>login</html>", 200, { "Content-Type": "text/html" });
    await expect(fetchFile("/template")).rejects.toThrow("No se pudo completar. Intente de nuevo.");
});

test("a refusal says why", async () => {
    answerWith("{}", 401);
    await expect(fetchFile("/template")).rejects.toThrow("La sesión terminó. Vuelva a ingresar.");
    answerWith("{}", 403);
    await expect(fetchFile("/template")).rejects.toThrow("No tiene permiso para hacerlo.");
    answerWith('{"error":"Financiero no responde."}', 422);
    await expect(fetchFile("/template")).rejects.toThrow("Financiero no responde.");
    answerWith("<html>500</html>", 500);
    await expect(fetchFile("/template")).rejects.toThrow("No se pudo completar. Intente de nuevo.");

    globalThis.fetch = async () => { throw new TypeError("Failed to fetch"); };
    await expect(fetchFile("/template")).rejects.toThrow("No se pudo comunicar con el servidor.");
});
