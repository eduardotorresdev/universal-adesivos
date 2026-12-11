import { Button, Checkbox, Logo, TextInput } from '@components';
import { faRightToBracket } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { useForm } from 'react-hook-form';
import { yupResolver } from '@hookform/resolvers/yup';
import * as yup from "yup";
import { Link } from 'react-router-dom';
import './Login.sass'
import { useSession } from '@cms/hooks';

type LoginData = {
    email: string;
    senha: string;
    lembrar_senha: boolean;
};

const schema = yup.object({
    email: yup.string().email().required().label("E-mail"),
    senha: yup.string().required().label("Senha")
}).required();

export const Login = () => {
    const { loading, login } = useSession();
    const { register, handleSubmit, formState: { errors } } = useForm<LoginData>({
        resolver: yupResolver(schema)
    });

    const onSubmit = (data: LoginData) => {
        login(data);
    };

    return (
        <form onSubmit={handleSubmit(onSubmit)} className="login">
            <div className="login__form">
                <a href="" className="login__link">
                    <Logo className='login__logo' />
                </a>
                <h4 className="title login__title">
                    Painel de gerenciamento
                </h4>
                <TextInput register={register} name="email" label="E-mail" errorMessage={errors.email?.message} />
                <TextInput register={register} type="password" name="senha" label="Senha" errorMessage={errors.senha?.message} />
                <div className="login__helpers">
                    <Checkbox register={register} name="lembrar_senha">Lembrar senha</Checkbox>
                    <Link to="/esqueci-a-senha">Esqueci a senha</Link>
                </div>
                <Button className="login__action" loading={loading}>
                    Entrar <FontAwesomeIcon icon={faRightToBracket} />
                </Button>
            </div>
            <div className="login__border"></div>
        </form>
    );
}