import { Button, Logo, TextInput } from '@components';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { useForm } from 'react-hook-form';
import { yupResolver } from '@hookform/resolvers/yup';
import * as yup from "yup";
import './Login.sass'
import { useSession } from '@cms/hooks';
import { faPaperPlane } from '@fortawesome/free-regular-svg-icons';
import { faArrowLeft } from '@fortawesome/free-solid-svg-icons';

type EsqueciData = {
    email: string;
};

const schema = yup.object({
    email: yup.string().email().required().label("E-mail")
}).required();

export const EsqueciSenha = () => {
    const { loading, recuperarSenha } = useSession();
    const { register, handleSubmit, formState: { errors } } = useForm<EsqueciData>({
        resolver: yupResolver(schema)
    });

    const onSubmit = (data: EsqueciData) => {
        recuperarSenha(data);
    };

    return (
        <form onSubmit={handleSubmit(onSubmit)} className="login">
            <div className="login__form">
                <a href="/" className="login__link">
                    <Logo className='login__logo' />
                </a>
                <div className="login__helpers">
                    <Button style="default" className='login__back' link to="/login">
                        <FontAwesomeIcon icon={faArrowLeft} /> Voltar
                    </Button>
                    <h4 className="title login__title">
                        Esqueci a senha
                    </h4>
                </div>
                <TextInput
                    register={register}
                    name="email"
                    label="E-mail"
                    errorMessage={errors.email?.message}
                    helperText="Digite aqui o seu e-mail para alterar a sua senha" />
                <Button className="login__action" loading={loading}>
                    Enviar recuperação de senha <FontAwesomeIcon icon={faPaperPlane} />
                </Button>
            </div>
            <div className="login__border"></div>
        </form>
    );
}