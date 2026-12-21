import { bindValidator } from "../validators";

const form = document.querySelector<HTMLFormElement>(".cadastro__form");

if (form) {
    const validator = bindValidator(form);

    form.addEventListener("submit", (e) => {
        if (!validator.validate()) e.preventDefault();
    });

    // Voltou com erro do servidor: recarrega as cidades do estado escolhido e reaplica a cidade.
    const estado = form.querySelector<HTMLSelectElement>('select[name="estado_id"]');
    const cidade = form.querySelector<HTMLSelectElement>('select[name="cidade_id"]');
    const antiga = form.dataset.cidade;
    if (estado && cidade && estado.value !== "0") {
        if (antiga) cidade.setAttribute("data-id", antiga);
        estado.dispatchEvent(new Event("change"));
    }
}
