import { afterEach, describe, expect, it, vi } from "vitest";

describe("api do CMS", () => {
    afterEach(() => {
        localStorage.clear();
        vi.resetModules();
    });

    it("sem token no localStorage, não manda Authorization (nada de \"Bearer null\")", async () => {
        const { default: api } = await import("./api");
        expect(api.defaults.headers.common["Authorization"]).toBeUndefined();
    });

    it("com token, manda o Bearer", async () => {
        localStorage.setItem("@universal:token", "1|abc");
        const { default: api } = await import("./api");
        expect(api.defaults.headers.common["Authorization"]).toBe("Bearer 1|abc");
    });
});
