/** Plataformas de device token aceitas pelo backend (`plataforma` enum). */
export type DevicePlataforma = 'ios' | 'android';

/** Corpo do registro em `POST /api/dispositivos/tokens`. */
export type DeviceTokenPayload = {
  token: string;
  plataforma: DevicePlataforma;
  /** Só quando a pessoa mexe no interruptor de ofertas; sem ele o backend mantém o aceite. */
  ofertas?: boolean;
};
