import { Button, Logo, TextInput } from '@components';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { useForm } from 'react-hook-form';
import { yupResolver } from '@hookform/resolvers/yup';
import * as yup from "yup";
import './Login.sass'
import { useSession } from '@cms/hooks';
import { faPaperPlane } from '@fortawesome/free-regular-svg-icons';
import { faArrowLeft } from '@fortawesome/free-solid-svg-icons';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { useEffect } from 'react';

type AtualizarSenhaData = {
    senha: string;
    senha_confirmation: string;
};

const schema = yup.object({
    senha: yup.string().required().min(8).label("Senha"),
    senha_confirmation: yup.string().required().min(8)
        .oneOf([yup.ref('senha'), null], 'As senhas não coincidem')
        .label("Confirmação de senha")
}).required();

export const AtualizarSenha = () => {
    const { loading, atualizarSenha } = useSession();
    const { register, handleSubmit, formState: { errors } } = useForm<AtualizarSenhaData>({
        resolver: yupResolver(schema)
    });
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const token = searchParams.get('token');

    useEffect(() => {
        if (token === null || token === '')
            navigate('/login')
    }, [])

    const onSubmit = async (data: AtualizarSenhaData) => {
        if (token) {
            await atualizarSenha({ ...data, token });
            navigate('/login')
        }
    };

    return (
        <form onSubmit={handleSubmit(onSubmit)} className="login">
            <div className="login__form">
                <a href="/" className="login__link">
                    <Logo className='login__logo' />
                </a>
                <div className="login__helpers">
                    <Button style="default" className='login__back' link to="/login">
                        <FontAwesomeIcon icon={faArrowLeft} /> Ir para o login
                    </Button>
                    <h4 className="title login__title">
                        Atualizar senha
                    </h4>
                </div>
                <TextInput
                    register={register}
                    type="password"
                    name="senha"
                    label="Senha"
                    errorMessage={errors.senha?.message}
                    helperText="Senha com no mínimo de 8 caracteres" />
                <TextInput
                    register={register}
                    type="password"
                    name="senha_confirmation"
                    label="Confirmação de senha"
                    errorMessage={errors.senha_confirmation?.message}
                    helperText="A confirmação deve ser idêntica a senha inserida" />
                <Button className="login__action" loading={loading}>
                    Atualizar senha <FontAwesomeIcon icon={faPaperPlane} />
                </Button>
            </div>
            <div className="login__border"></div>
        </form>
    );
}