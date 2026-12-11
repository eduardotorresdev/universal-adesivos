/**
 * Mapa de mensagens de cupom (U5) — cada um dos 7 códigos vira texto PT-BR não
 * vazio; código desconhecido/ausente cai no fallback genérico.
 */
import { couponMessage } from '@/modules/cart/logic/couponMessages';

const CODES = [
  'CUPOM_NAO_ENCONTRADO',
  'CUPOM_INATIVO',
  'CUPOM_EXPIRADO',
  'CUPOM_ABAIXO_MINIMO',
  'CUPOM_LIMITE_GLOBAL',
  'CUPOM_LIMITE_CLIENTE',
  'CUPOM_EXIGE_LOGIN',
];

describe('couponMessage', () => {
  it('U5 mapeia os 7 códigos para mensagens PT-BR distintas e não vazias', () => {
    const msgs = CODES.map((c) => couponMessage(c));
    msgs.forEach((m) => expect(m.trim().length).toBeGreaterThan(0));
    expect(new Set(msgs).size).toBe(CODES.length); // sem colisão
  });

  it('CUPOM_EXIGE_LOGIN pede login explicitamente', () => {
    expect(couponMessage('CUPOM_EXIGE_LOGIN')).toMatch(/login/i);
  });

  it('código desconhecido / nulo → fallback genérico', () => {
    const fallback = couponMessage('QUALQUER_OUTRA_COISA');
    expect(fallback).toMatch(/cupom/i);
    expect(couponMessage(null)).toBe(fallback);
    expect(couponMessage(undefined)).toBe(fallback);
    expect(couponMessage('')).toBe(fallback);
  });
});
