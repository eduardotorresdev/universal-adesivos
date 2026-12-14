import { expect, test } from "@playwright/test";

// Issue #163: em tela estreita o select nativo do modal cortava "embalagem com 5 un…". Usa o rótulo curto
// do app ("Pacote 5 un.", "1 un."), com o completo no aria-label; na tela larga, segue o completo.

async function abrirModal(page: import("@playwright/test").Page) {
    await page.goto("/login");
    await page.fill('input[name="email"]', "user3@example.com");
    await page.fill('input[name="senha"]', "password");
    await page.click('button[type="submit"]');
    await page.waitForURL((url) => !url.pathname.includes("login"));
    await page.goto("/");
    // Um produto com mais de uma embalagem: o select tem 2+ opções.
    const card = page.locator(".produtos__item").filter({ hasText: "o pacote com" }).first();
    await card.locator(".produto__action").click();
    return page.locator(".modal--open select");
}

test.describe("tela estreita (320 px)", () => {
    test.use({ viewport: { width: 320, height: 640 }, isMobile: true, hasTouch: true });

    test("opções com o rótulo curto e o completo no aria-label", async ({ page }) => {
        const select = await abrirModal(page);
        const opcoes = await select.locator("option").allInnerTexts();
        expect(opcoes.length).toBeGreaterThan(1);
        for (const opcao of opcoes) expect(opcao.trim()).toMatch(/^((Pacote|Cartela) )?\d+ (un\.|par|pares)$/);
        await expect(select).toHaveAttribute("aria-label", /^Pacote: \S/);
    });
});

test("tela larga: segue o rótulo completo", async ({ page }) => {
    const select = await abrirModal(page);
    const opcoes = await select.locator("option").allInnerTexts();
    expect(opcoes.some((o) => /embalagem|unidade/i.test(o))).toBe(true);
});
