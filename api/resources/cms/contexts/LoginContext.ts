import React from 'react'

export interface LoginUser {
    id: number,
    name: string,
    email: string
}

export interface LoginState {
    isLogged: boolean,
    user: LoginUser|null,
    permissions: Array<{[name: string]: string}>
}

export interface LoginContextProps extends LoginState {
    setUser: React.Dispatch<React.SetStateAction<LoginState>>
}

export const LoginContext = React.createContext<LoginContextProps>({
    isLogged: false,
    user: null,
    setUser: () => {},
    permissions: []
})

export const LoginProvider = LoginContext.Provider