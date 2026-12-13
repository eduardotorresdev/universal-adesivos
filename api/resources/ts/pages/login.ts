import { bindValidator } from "../validators";

const form = document.querySelector<HTMLFormElement>(".login__form");

if(form) {
    const validator = bindValidator(form);
    const submit = form.querySelector<HTMLButtonElement>('button[type="submit"]');
    const rotuloOriginal = submit?.innerHTML ?? '';

    const emailFields = form.querySelectorAll<HTMLInputElement>('input[name="email"]');

    emailFields.forEach((field) => {
        field.addEventListener('blur', () => {
            field.value = field.value.trim();
        });
    });

    form.addEventListener('submit', (e) => {
        emailFields.forEach((field) => {
            field.value = field.value.trim();
        });

        if(!validator.validate()) {
            e.preventDefault();
            return;
        }

        // Trava o envio até a resposta: cliques repetidos geravam e-mails duplicados (#82).
        if(submit) {
            submit.disabled = true;
            submit.textContent = 'Enviando…';
        }
    });

    // Voltar pelo histórico (bfcache) traz a página com o botão ainda travado.
    window.addEventListener('pageshow', (e) => {
        if(e.persisted && submit) {
            submit.disabled = false;
            submit.innerHTML = rotuloOriginal;
        }
    });
}