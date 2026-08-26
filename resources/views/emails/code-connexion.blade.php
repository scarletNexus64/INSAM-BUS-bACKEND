{{-- Email du code de connexion : mise en forme par tableaux et styles
     en ligne, seule technique fiable dans les clients de messagerie. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Code de connexion INSAM BUS</title>
</head>
<body style="margin:0; padding:0; background-color:#FBFBF8;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#FBFBF8; padding:32px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px; background-color:#FFFFFF; border:3px solid #0B0B0F; border-radius:14px;">

                {{-- Bandeau de marque --}}
                <tr>
                    <td style="padding:20px 24px; border-bottom:3px solid #0B0B0F;">
                        <span style="font-family:Helvetica,Arial,sans-serif; font-size:19px; font-weight:800; color:#11296B; letter-spacing:-0.4px;">INSAM</span>
                        <span style="display:inline-block; margin-left:6px; padding:3px 8px; background-color:#FFC01E; border:2px solid #0B0B0F; border-radius:6px; font-family:Helvetica,Arial,sans-serif; font-size:15px; font-weight:800; color:#0B0B0F;">BUS</span>
                    </td>
                </tr>

                <tr>
                    <td style="padding:28px 24px 8px;">
                        <h1 style="margin:0; font-family:Helvetica,Arial,sans-serif; font-size:26px; font-weight:800; color:#0B0B0F; letter-spacing:-0.6px;">
                            Ton code de connexion.
                        </h1>
                        <p style="margin:10px 0 0; font-family:Helvetica,Arial,sans-serif; font-size:15px; line-height:1.5; color:#6B6B76;">
                            Saisis ce code dans l’application pour ouvrir ta session.
                        </p>
                    </td>
                </tr>

                {{-- Le code, seul element que le lecteur cherche vraiment --}}
                <tr>
                    <td style="padding:20px 24px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#1B4FD8; border:3px solid #0B0B0F; border-radius:14px;">
                            <tr>
                                <td align="center" style="padding:22px 12px;">
                                    <span style="font-family:'Courier New',Courier,monospace; font-size:40px; font-weight:700; letter-spacing:10px; color:#FFFFFF;">{{ $code }}</span>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <tr>
                    <td style="padding:0 24px 24px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#FFF3D1; border:2px solid #0B0B0F; border-radius:10px;">
                            <tr>
                                <td style="padding:12px 14px; font-family:Helvetica,Arial,sans-serif; font-size:13.5px; line-height:1.5; color:#0B0B0F;">
                                    Ce code expire dans <strong>{{ $dureeMinutes }} minutes</strong> et ne sert qu’une fois.
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <tr>
                    <td style="padding:0 24px 28px;">
                        <p style="margin:0; font-family:Helvetica,Arial,sans-serif; font-size:13px; line-height:1.5; color:#6B6B76;">
                            Tu n’as pas demandé ce code ? Ignore simplement ce message : sans lui, personne ne peut ouvrir de session avec ton adresse.
                        </p>
                    </td>
                </tr>

                <tr>
                    <td style="padding:16px 24px; border-top:2px solid #0B0B0F; background-color:#FBFBF8; border-radius:0 0 11px 11px;">
                        <p style="margin:0; font-family:Helvetica,Arial,sans-serif; font-size:12px; color:#6B6B76;">
                            INSAM BUS — transport étudiant de l’INSAM.
                        </p>
                    </td>
                </tr>

            </table>
        </td>
    </tr>
</table>
</body>
</html>
