import { canalUrl, mailtoUrl, telUrl, waMeUrl } from '@/modules/atendimento';

describe('deep link builders', () => {
  it('waMeUrl monta https://wa.me com o destino', () => {
    expect(waMeUrl('5599991236976')).toBe('https://wa.me/5599991236976');
  });

  it('telUrl monta tel: com os dígitos', () => {
    expect(telUrl('559935255767')).toBe('tel:559935255767');
  });

  it('mailtoUrl monta mailto:', () => {
    expect(mailtoUrl('atendimento@universaladesivos.com.br')).toBe(
      'mailto:atendimento@universaladesivos.com.br',
    );
  });
});

describe('canalUrl', () => {
  it('escolhe o builder pelo tipo do canal', () => {
    expect(canalUrl({ tipo: 'whatsapp', destino: '5599991236976' })).toBe('https://wa.me/5599991236976');
    expect(canalUrl({ tipo: 'telefone', destino: '559935255767' })).toBe('tel:559935255767');
    expect(canalUrl({ tipo: 'email', destino: 'a@b.com' })).toBe('mailto:a@b.com');
  });
});
