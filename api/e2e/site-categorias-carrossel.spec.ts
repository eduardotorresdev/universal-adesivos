import { expect, test } from "@playwright/test";

// O carrossel de tipos ficava em branco no desktop: com 7 por página, Pagination.getAt(índice do slide ativo)
// dava undefined, o erro abortava o mount e o Splide seguia com visibility: hidden.
for (const width of [1280, 390]) {
    test(`carrossel de tipos aparece na página de categoria (${width} px)`, async ({ page }) => {
        const erros: string[] = [];
        page.on("pageerror", (e) => erros.push(e.message));
        await page.setViewportSize({ width, height: 900 });
        await page.goto("/categorias/adesivos-de-tanque");
        await expect(page.locator(".categorias__splide")).toHaveClass(/is-initialized/);
        await expect(page.locator(".categorias__slide--active")).toBeVisible();
        expect(erros).toEqual([]);
    });
}
