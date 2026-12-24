# Telephony providers

**[English](#english)** · **[Français](#francais)**

<a id="english"></a>
## English

SwitchBoard and SwitchBoard Chat work with voip.ms, Twilio, SignalWire, Telnyx and Plivo. Each committee chooses its
own provider in *Account information*.

> **The four new providers have not been tried with their real APIs.** They were tested against simulated services
> built from their documentation. The application says "not tested with the real API" next to each one. Before you use
> one for a help line, make a real call (answered and unanswered) and send a real text both ways.

### Costs

US dollars, list prices read on 2026-12-24. Prices change: check the linked page before choosing.

| Provider | Canadian number, per month | Call received, per minute | Call forwarded, per minute | Text message |
|---|---|---|---|---|
| [Twilio](https://www.twilio.com/en-us/voice/pricing/ca) | 1.15 | 0.0085 | 0.0140 | [0.0083](https://www.twilio.com/en-us/sms/pricing/ca), plus 0.0064 to 0.0087 carrier fee when sending |
| [SignalWire](https://signalwire.com/pricing) | 0.50 | 0.0066 | 0.0080 | 0.00415, carrier fees may apply |
| [Plivo](https://www.plivo.com/voice/pricing/ca/) | 0.75 | 0.0075 | 0.0120 | [0.0077](https://www.plivo.com/sms/pricing/ca/), plus 0.0072 to 0.0100 carrier fee when sending |
| [Telnyx](https://telnyx.com/pricing/voice-api) (**US prices**, none published for Canada) | from 1.00 | 0.0052 | 0.0070 | [0.004](https://telnyx.com/pricing/messaging), plus carrier fee |
| voip.ms, for comparison (third-party sources) | about 0.85 | about 0.009 | about 0.005 to 0.01 | about 0.0075 |

**An answered call costs both legs**: the minute received from the caller and the minute forwarded to the volunteer.

Example for one month: 1 number, 100 answered calls of 10 minutes, 250 texts received and 250 sent.

| Provider | Month |
|---|---|
| SignalWire | about 17, before any carrier fee |
| Plivo | about 26 to 27 |
| Twilio | about 29 to 30 |
| Telnyx (US prices) | about 15, before carrier fees |
| voip.ms | about 19 to 24 |

Not in these figures: taxes, voicemail recording (Twilio lists 0.0025 per minute), rounding of call durations, and
phones that answer without accepting (a volunteer's own voicemail is also a billed call). A long text, or one with
characters such as `ê` or `ç`, is billed as several messages.

### How calls work

voip.ms rings its own ring group, which SwitchBoard keeps up to date. The other providers have no ring group that
SwitchBoard manages: **SwitchBoard answers each call itself**.

1. The provider asks your SwitchBoard server what to do.
2. All volunteers on call ring at once; they see the help line's number.
3. A volunteer who answers presses 1 to accept (if the calendar setting asks for it).
4. If nobody accepts, the caller leaves a message. It is emailed to the committee as an attachment, then deleted at the
   provider. If the email cannot be sent, the message stays at the provider.

### Differences from voip.ms

- **Your server must be reachable when someone calls.** Set a backup number or address at the provider, by hand, in
  case it is not.
- At most **10 phones** ring at once.
- One ring duration for everyone: the longest of the volunteers on call.
- With Twilio, when a phone answers, the others stop ringing, even if it is that volunteer's voicemail. SwitchBoard
  then tries the other volunteers **one at a time**. The same is done for SignalWire and Telnyx.
- With Plivo, if one volunteer must press 1, everyone must.
- Messages are limited to 3 minutes and end after 10 seconds of silence.
- **Call statistics and cost reports are voip.ms only.** Other committees are skipped, and the log says so.
- Voicemails and texts pass through a US company. For a Quebec committee, consider this under Law 25.

### Setting up

You need an HTTPS address for SwitchBoard (and for SwitchBoard Chat if you use texts) with a certificate from a public
authority. SwitchBoard Chat creates a self-signed certificate by default, which is not enough here: put it behind a
reverse proxy with a real certificate that keeps the `Host` header.

1. At the provider, open an account, add funds and buy a Canadian number that handles calls and texts. Ask them what
   registration they require to send texts (in the US, texting from a regular 10-digit number requires A2P 10DLC
   registration; the requirements for Canada were not confirmed).
2. In SwitchBoard, *Account information*: choose the provider, enter the number and these identifiers, then save.

   | Provider | What to enter |
   |---|---|
   | Twilio | Account SID, Auth Token |
   | SignalWire | Project ID, API Token, space (`yourspace.signalwire.com`), Signing Key |
   | Telnyx | API Key; Public Key (needed for texts); account ID optional |
   | Plivo | Auth ID, Auth Token |

3. Copy the **address for incoming calls** shown on the same page. At the provider, set it as the number's voice
   webhook, method **POST** (Twilio: "A call comes in"; Telnyx: a TeXML application; Plivo: the "Answer URL" of an XML
   application; SignalWire: the number's cXML voice webhook). Keep this address secret.
4. For texts, open *SwitchBoard Chat Account Information* in SwitchBoard, copy the address shown (`…/sms_api/<provider>?…`) and set
   it as the number's messaging webhook at the provider, method POST.
5. An administrator can run the account diagnostic from the administration console. Then test: an answered call, an unanswered one (check that the email arrives),
   a text in each direction, and `HELP` and `STOP`.

### Not confirmed until tried with a real account

- All four: that calls, recordings, texts and request signatures behave as their documentation says.
- Twilio: the behaviour when several phones ring and one answers without accepting.
- Plivo: how "press 1" behaves with several phones ringing, what happens if nobody presses 1, and how signatures handle
  accented characters.
- Telnyx: call requests are protected by the secret address only (their signature for these requests is not
  documented). Canadian prices are not published.
- SignalWire and Telnyx: the addresses their recordings are downloaded from. If they differ from what is expected,
  the message is not emailed and stays at the provider.

---

<a id="francais"></a>
## Français

SwitchBoard et SwitchBoard Chat fonctionnent avec voip.ms, Twilio, SignalWire, Telnyx et Plivo. Chaque comité choisit
son fournisseur dans *Informations du compte*.

> **Les quatre nouveaux fournisseurs n'ont pas été essayés avec leur API réelle.** Ils ont été testés contre des
> services simulés construits d'après leur documentation. L'application affiche « non testé avec l'API réelle » à côté
> de chacun. Avant d'en utiliser un pour une ligne d'aide, faites un vrai appel (répondu et non répondu) et un vrai
> texto dans les deux sens.

### Coûts

Dollars américains, prix courants lus le 2026-12-24. Les prix changent : vérifiez la page liée avant de choisir.

| Fournisseur | Numéro canadien, par mois | Appel reçu, par minute | Appel transféré, par minute | Texto |
|---|---|---|---|---|
| [Twilio](https://www.twilio.com/en-us/voice/pricing/ca) | 1,15 | 0,0085 | 0,0140 | [0,0083](https://www.twilio.com/en-us/sms/pricing/ca), plus 0,0064 à 0,0087 de frais d'opérateur à l'envoi |
| [SignalWire](https://signalwire.com/pricing) | 0,50 | 0,0066 | 0,0080 | 0,00415, frais d'opérateur possibles |
| [Plivo](https://www.plivo.com/voice/pricing/ca/) | 0,75 | 0,0075 | 0,0120 | [0,0077](https://www.plivo.com/sms/pricing/ca/), plus 0,0072 à 0,0100 de frais d'opérateur à l'envoi |
| [Telnyx](https://telnyx.com/pricing/voice-api) (**prix américains**, aucun publié pour le Canada) | à partir de 1,00 | 0,0052 | 0,0070 | [0,004](https://telnyx.com/pricing/messaging), plus frais d'opérateur |
| voip.ms, pour comparer (sources tierces) | environ 0,85 | environ 0,009 | environ 0,005 à 0,01 | environ 0,0075 |

**Un appel répondu coûte les deux côtés** : la minute reçue de l'appelant et la minute transférée au répondant.

Exemple pour un mois : 1 numéro, 100 appels répondus de 10 minutes, 250 textos reçus et 250 envoyés.

| Fournisseur | Mois |
|---|---|
| SignalWire | environ 17, avant les frais d'opérateur |
| Plivo | environ 26 à 27 |
| Twilio | environ 29 à 30 |
| Telnyx (prix américains) | environ 15, avant les frais d'opérateur |
| voip.ms | environ 19 à 24 |

Ne sont pas comptés : les taxes, l'enregistrement des messages vocaux (Twilio affiche 0,0025 par minute),
l'arrondi des durées d'appel et les téléphones qui répondent sans accepter (la messagerie d'un bénévole est aussi un
appel facturé). Un long texto, ou un texto avec des caractères comme `ê` ou `ç`, est facturé comme plusieurs messages.

### Comment se passent les appels

voip.ms fait sonner son propre « ring group », que SwitchBoard tient à jour. Chez les autres fournisseurs, il n'y a
pas de tel groupe géré par SwitchBoard : **SwitchBoard répond lui-même à chaque appel**.

1. Le fournisseur demande à votre serveur SwitchBoard quoi faire.
2. Tous les répondants de garde sonnent en même temps ; ils voient le numéro de la ligne.
3. Le répondant qui décroche fait le 1 pour accepter (si le réglage de l'agenda le demande).
4. Si personne n'accepte, l'appelant laisse un message. Il est envoyé au comité par courriel en pièce jointe, puis
   effacé chez le fournisseur. Si le courriel ne part pas, le message reste chez le fournisseur.

### Différences avec voip.ms

- **Votre serveur doit être joignable au moment de l'appel.** Réglez à la main chez le fournisseur un numéro ou une
  adresse de secours.
- Au plus **10 téléphones** sonnent en même temps.
- Une seule durée de sonnerie pour tous : la plus longue des répondants de garde.
- Chez Twilio, dès qu'un téléphone répond, les autres cessent de sonner, même si c'est la messagerie de ce répondant.
  SwitchBoard essaie alors les autres répondants **un à un**. Il fait de même chez SignalWire et Telnyx.
- Chez Plivo, si un répondant doit faire le 1, tous doivent le faire.
- Les messages sont limités à 3 minutes et se terminent après 10 secondes de silence.
- **Les statistiques d'appels et les rapports de coûts restent propres à voip.ms.** Les autres comités sont sautés, et
  le journal le dit.
- Les messages vocaux et les textos passent par une entreprise américaine. Pour un comité du Québec, à considérer au
  regard de la Loi 25.

### Mise en service

Il faut une adresse HTTPS pour SwitchBoard (et pour SwitchBoard Chat si vous utilisez les textos) avec un certificat
d'une autorité publique. SwitchBoard Chat crée par défaut un certificat autosigné, qui ne suffit pas ici : placez-le
derrière un mandataire inverse avec un vrai certificat, qui conserve l'en-tête `Host`.

1. Chez le fournisseur, ouvrez un compte, ajoutez des fonds et achetez un numéro canadien qui gère les appels et les
   textos. Demandez-lui quelle inscription il exige pour envoyer des textos (aux États-Unis, l'envoi depuis un numéro
   ordinaire à 10 chiffres exige une inscription A2P 10DLC ; les exigences pour le Canada n'ont pas été confirmées).
2. Dans SwitchBoard, *Informations du compte* : choisissez le fournisseur, entrez le numéro et ces identifiants, puis
   enregistrez.

   | Fournisseur | À entrer |
   |---|---|
   | Twilio | Account SID, Auth Token |
   | SignalWire | Project ID, API Token, espace (`monespace.signalwire.com`), Signing Key |
   | Telnyx | API Key ; Public Key (nécessaire pour les textos) ; identifiant du compte facultatif |
   | Plivo | Auth ID, Auth Token |

3. Copiez **l'adresse des appels** affichée sur la même page. Chez le fournisseur, inscrivez-la comme webhook vocal du
   numéro, méthode **POST** (Twilio : « A call comes in » ; Telnyx : une application TeXML ; Plivo : l'« Answer URL »
   d'une application XML ; SignalWire : le webhook vocal cXML du numéro). Gardez cette adresse secrète.
4. Pour les textos, ouvrez *Informations SwitchBoard Chat du compte* dans SwitchBoard, copiez l'adresse affichée
   (`…/sms_api/<fournisseur>?…`) et inscrivez-la comme webhook de messagerie du numéro, méthode POST.
5. Un administrateur peut lancer le diagnostic du compte depuis la console d'administration. Essayez ensuite : un appel répondu, un appel sans réponse (vérifiez que le
   courriel arrive), un texto dans chaque sens, et `AIDE` et `ARRET`.

### Non confirmé avant un essai avec un vrai compte

- Les quatre : que les appels, les enregistrements, les textos et les signatures des requêtes se comportent comme leur
  documentation le dit.
- Twilio : le comportement quand plusieurs téléphones sonnent et que l'un répond sans accepter.
- Plivo : le fonctionnement du « faites le 1 » quand plusieurs téléphones sonnent, ce qui arrive si personne ne le fait,
  et la signature des caractères accentués.
- Telnyx : les requêtes d'appel sont protégées par l'adresse secrète seulement (leur signature n'est pas documentée
  pour ces requêtes). Les prix canadiens ne sont pas publiés.
- SignalWire et Telnyx : les adresses d'où leurs enregistrements sont téléchargés. Si elles diffèrent de ce qui est
  attendu, le message n'est pas envoyé par courriel et reste chez le fournisseur.
