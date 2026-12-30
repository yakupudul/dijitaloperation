# 2027 fiyatları: panelin varsayılanları

`fiyat-2027.patch`, 1ed9939e üstüne uygulanır (`git apply`). Sonraki güncellemeye eklenir; tek başına güncelleme gerektirmez.

- resources/prompts/moximu-price-list.md: fiyat listesinin başlangıç metni (panelde elle yazılan liste varsa o geçerlidir).
- resources/prompts/sales-reply.md: örnek tekliflerdeki iki tutar.
- FinanceSettings::DEFAULTS['list']: Finans'taki "liste" sütunu.
- İki testin beklediği tutarlar. Testler henüz çalıştırılmadı.
