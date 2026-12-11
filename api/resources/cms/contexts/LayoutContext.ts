import React from 'react'


export interface LayoutState {
    sidebarShow: boolean,
}

export interface LayoutContextProps extends LayoutState {
    setLayout: React.Dispatch<React.SetStateAction<LayoutState>>
}

export const LayoutContext = React.createContext<LayoutContextProps>({
    sidebarShow: false,
    setLayout: () => {}
})

export const LayoutProvider = LayoutContext.Provider