import { expect, test } from "@playwright/test";

// Issue #160: no iPhone SE (320 px) a página do site ficava mais larga que a tela (setas do carrossel de
// categorias 50 px para fora e o vão do cabeçalho); o navegador abria a página "afastada" e o modal de
// adicionar saía pela direita, escondendo o botão de fechar. Confere de 320 a 375 px.

for (const largura of [320, 375]) {
    test.describe(`site em ${largura} px`, () => {
        test.use({ viewport: { width: largura, height: 640 }, isMobile: true, hasTouch: true });

        test("a página não passa da tela e o modal de adicionar cabe inteiro", async ({ page }) => {
            await page.goto("/login");
            await page.fill('input[name="email"]', "user3@example.com");
            await page.fill('input[name="senha"]', "password");
            await page.click('button[type="submit"]');
            await page.waitForURL((url) => !url.pathname.includes("login"));
            await page.goto("/");

            const larguras = () =>
                page.evaluate(() => ({ janela: window.innerWidth, documento: document.documentElement.scrollWidth }));
            expect(await larguras()).toEqual({ janela: largura, documento: largura });

            await page.locator(".produto__action").first().click();
            const modal = page.locator(".modal--open .modal__wrap");
            await expect(modal).toBeVisible();
            // Espera a transição de escala (0.8 → 1) terminar: a largura para de mudar.
            let anterior = -1;
            await expect
                .poll(async () => {
                    const largura = (await modal.boundingBox())!.width;
                    const estavel = largura === anterior;
                    anterior = largura;
                    return estavel;
                })
                .toBe(true);

            const caixa = (await modal.boundingBox())!;
            expect(caixa.x).toBeGreaterThanOrEqual(0);
            expect(caixa.x + caixa.width).toBeLessThanOrEqual(largura);
            const fechar = (await page.locator(".modal--open .modal__close").boundingBox())!;
            expect(fechar.x + fechar.width).toBeLessThanOrEqual(largura);
        });
    });
}
