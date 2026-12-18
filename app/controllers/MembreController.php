<?php
require_once APP_PATH . 'models/Membre.php';
require_once APP_PATH . 'models/Engagement.php';
require_once APP_PATH . 'models/Payment.php';
require_once APP_PATH . 'models/Enseignement.php';
require_once APP_PATH . 'models/Session.php';
require_once APP_PATH . 'models/Tokens.php';
require_once APP_PATH . 'models/ActionsRaisons.php';
require_once APP_PATH . 'models/Pays.php';
require_once APP_PATH . 'models/Villes.php';
require_once APP_PATH . 'models/Pdf.php';
require_once APP_PATH . 'helpers/SendMail.php';

class MembreController extends Controller 
{    
    private $MembreModel;  
    private $EngagementModel;
    private $PaymentModel;
    private $EnseignementModel;
    private $SendMailModel;
    private $TokensModel;
    private $ActionsRaisonsModel;
    private $PaysModel;
    private $PdfModel;
    private $VillesModel;
    private $SessionModel;

    public function __construct()
    {        
        $this->MembreModel = new Membre();
        $this->EngagementModel = new Engagement();
        $this->PaymentModel = new Payment();
        $this->TokensModel = new Tokens();
        $this->SessionModel = new Sessions();
        $this->EnseignementModel = new Enseignement();
        $this->ActionsRaisonsModel = new ActionsRaisons();
        $this->PaysModel = new Pays();
        $this->PdfModel = new Pdf();
        $this->VillesModel = new Villes();
        $this->SendMailModel = new SendMail();
 
    }

    public function index() 
    {
        Utils::redirect('/');
    }

    public function integration() 
    {
        if(Session::get('membre') || Session::get('enseignant')) Utils::redirect('/');
        $lastSession = $this->SessionModel->latest();

        $inSession = $lastSession && Helper::isTodayInSession($lastSession->date_debut, $lastSession->date_fin);
        if($inSession)
        {
            Utils::redirect('integrations');
        }

        $ip = Utils::getUserIP();
        $pays = Helper::getCountryByIp();

        $inviteToken = $_GET['tk'] ?? null;
        $inviteMemberId = $_GET['invite'] ?? null;
        $isInvited = false;
        $inviteMember = null;
        $inviteRecord = null;

        if($inviteMemberId && $inviteToken)
        {
            $inviteRecord = $this->TokensModel->findByUserAndToken($inviteMemberId, $inviteToken);
            if($inviteRecord && !Utils::isTokenExpired($inviteRecord->expired_at))
            {
                $isInvited = true;
                $inviteMember = $this->MembreModel->findByMemberId($inviteMemberId);
            }
        }
        
        $Membre = $this->MembreModel->findByWhere('ip_address', $ip);
        if(!$isInvited && $Membre) 
        {
            $RaisonRejet = $this->ActionsRaisonsModel->find($Membre->member_id, ARRAY_ACTIONS_RAISONS[0]);
            if($RaisonRejet)
            {
               $heureTest = Utils::addHours($RaisonRejet->created_at, 48);
               $now = date('Y-m-d H:i:s');
               if($heureTest > $now) 
                {
                    // Utils::redirect('itgtrjt/'. $Membre->member_id);
                }
                else {
                    $this->MembreModel->delete($Membre->member_id);
                }
            }
        }
        
        $dbEmails = $this->MembreModel->getEmails();
        foreach ($dbEmails as $dbEmail) 
        {
            $dbEmails[] = $dbEmail->email;
        }
        
        $allPays = $this->PaysModel->getPays();
        // $allVilles = $this->VillesModel->getVilles();

        $dbNationalite = [];
        $dbPays = [];

        foreach ($allPays as $allPay) 
        {
            $dbNationalite[] = $allPay->nationalite;
            $dbPays[] = $allPay->pays;
        }

        $dbPhoneNumbers = $this->MembreModel->getPhoneNumbers();
        foreach ($dbPhoneNumbers as $dbPhoneNumber) 
        {
            $dbPhoneNumbers[] = $dbPhoneNumber->phone_number;
        }

        $data = [
            'title' => 'Intégration',
            'description' => "Demande d'intégration à la communauté Lobola",
            'allPays' => $allPays,
            // 'allVilles' => $allVilles,
            'Pays' => $pays,
            'isInvited' => $isInvited,
            'inviteMember' => $inviteMember,
        ];

        Session::start();
        $integrationTempPhoto = $_SESSION['lobola_integration_temp_photo'] ?? null;
        if (is_array($integrationTempPhoto) && !empty($integrationTempPhoto['path']) && is_file($integrationTempPhoto['path'])) {
            $data['tempPhotoUrl'] = $integrationTempPhoto['url'] ?? null;
        }

        if(!$isInvited)
        {
            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['c_lobola_integration']))
            {
                Session::setFlash('error', 'Cette demande d’intégration n’est accessible qu’avec une invitation.');
            }

            $this->view('membre/integration', $data);
            return;
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['c_lobola_integration']))
        {
            if (!empty($_FILES['photo_file']['name']) && $_FILES['photo_file']['error'] === UPLOAD_ERR_OK) {
                $photoMime = mime_content_type($_FILES['photo_file']['tmp_name']);
                if (in_array($photoMime, ['image/jpeg', 'image/png', 'image/jpg'], true)) {
                    $tempDirectory = STORAGE_UPLOAD . 'integration-temp/';
                    if (!is_dir($tempDirectory) && !mkdir($tempDirectory, 0777, true)) {
                        Session::setFlash('error', 'Impossible de préparer la photo temporaire.');
                        $this->view('membre/integration', $data);
                        return;
                    }

                    $tempExtension = strtolower(pathinfo($_FILES['photo_file']['name'], PATHINFO_EXTENSION));
                    $tempFilename = bin2hex(random_bytes(16)) . '.' . $tempExtension;
                    $tempPath = $tempDirectory . $tempFilename;
                    if (move_uploaded_file($_FILES['photo_file']['tmp_name'], $tempPath)) {
                        $_SESSION['lobola_integration_temp_photo'] = [
                            'path' => $tempPath,
                            'url' => rtrim(BASE_URL, '/') . '/storage/uploads/integration-temp/' . rawurlencode($tempFilename),
                            'extension' => $tempExtension,
                        ];
                        $data['tempPhotoUrl'] = $_SESSION['lobola_integration_temp_photo']['url'];
                    }
                }
            }

            $nom_postnom = Utils::sanitize(trim($_POST['nom_postnom'] ?? ''));
            $sexe = Utils::sanitize(trim($_POST['sexe'] ?? ''));
            $date_naissance = Utils::sanitize(trim($_POST['date_naissance'] ?? ''));
            $domaine_etude = Utils::sanitize(trim($_POST['domaine_etude'] ?? ''));
            $nationalite = Utils::sanitize(trim($_POST['nationalite'] ?? ''));
            $email = filter_var(Utils::sanitize(trim($_POST['email'] ?? '')), FILTER_SANITIZE_EMAIL);
            $niveau_initiation = Utils::sanitize(trim($_POST['niveau_initiation'] ?? ''));
            $motivation = Utils::sanitize(trim($_POST['motivation'] ?? ''));
            $ou_connu = Utils::sanitize(trim($_POST['ou_connu'] ?? ''));
            $phone = preg_replace('/[\s().-]+/', '', Utils::sanitize(trim($_POST['phone'] ?? '')));
            $inviter_nom = Utils::sanitize(trim($_POST['inviter_nom'] ?? ''));
            $inviter_phone = preg_replace('/[\s().-]+/', '', Utils::sanitize(trim($_POST['inviter_phone'] ?? '')));
            $adresse = Utils::sanitize(trim($_POST['adresse'] ?? ''));
            $pswd = trim($_POST['pswd'] ?? '');
            $confirmPswd = trim($_POST['confirm_pswd'] ?? '');

            if(!$nom_postnom || !$sexe || !$date_naissance || !$domaine_etude || !$nationalite || !$email || !$niveau_initiation || !$motivation || !$ou_connu || !$phone || !$inviter_nom || !$inviter_phone || !$adresse || !$pswd || !$confirmPswd)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('membre/integration',  $data);
                return;
            }
            if (strlen($pswd) < 8) {
                Session::setFlash('error', 'Le mot de passe doit contenir au moins 8 caractères.');
                $this->view('membre/integration', $data);
                return;
            }
            if ($pswd !== $confirmPswd) {
                Session::setFlash('error', 'Les 2 mots de passe ne se correspondent pas.');
                $this->view('membre/integration', $data);
                return;
            }

            if(!in_array($sexe, ARRAY_TYPE_SEXE)) 
            {
                Session::setFlash('error', "Entrée correctement le sexe.");
                $this->view('membre/integration',  $data);
                return;
            }
            if(!in_array($niveau_initiation, ARRAY_TYPE_NIVEAU_INITIATION)) 
            {
                Session::setFlash('error', "Entrée correctement le niveau d'initiation.");
                $this->view('membre/integration',  $data);
                return;
            }

            if($date_naissance >= date('Y-m-d')) 
            {
                Session::setFlash('error', "La date de naissance n'est pas valide.");
                $this->view('membre/integration',  $data);
                return;
            }
            if(!Utils::isMajeur($date_naissance))
            {
                Session::setFlash('error', "Vous devez avoir moins de 14 ans pour intégrer la communauté.");
                $this->view('membre/integration',  $data);
                return;
            }
            if(in_array($email, $dbEmails))
            {
                Session::setFlash('error', 'Un membre avec cet email existe déjà.');
                $this->view('membre/integration', $data);
                return;
            }
            if(!in_array($nationalite, $dbNationalite))
            {
                Session::setFlash('error', 'Le pays saisi n\'est pas valide.');
                $this->view('membre/integration', $data);
                return;
            }
            if(!filter_var($email, FILTER_VALIDATE_EMAIL)) 
            {
                Session::setFlash('error', "L'adresse email n'est pas valide.");
                $this->view('membre/integration',  $data);
                return;
            }
            if(!preg_match('/^\+\d{7,15}$/', $phone))
            {
                Session::setFlash('error', "Entrée un numéro de téléphone en commençant par l'indicatif de votre pays. Ex: +243");
                $this->view('membre/integration', $data);
                return;
            }
            if(!preg_match('/^\+\d{7,15}$/', $inviter_phone))
            {
                Session::setFlash('error', "Entrée le numéro de téléphone de l'invitant en commençant par l'indicatif. Ex: +243");
                $this->view('membre/integration', $data);
                return;
            }
            if(in_array($phone, $dbPhoneNumbers))
            {
                Session::setFlash('error', 'Un membre avec ce numéro de téléphone existe déjà.');
                $this->view('membre/integration', $data);
                return;
            }

            $pays = $this->PaysModel->findWhere('nationalite', $nationalite)->pays;

            $resultUpload = false;
            $membreId = Utils::generateUuidV4();

            $dataAddMembre = [  
                'member_id'            => $membreId,
                'ip_address'           => $ip,
                'invited_by'           => $inviteMemberId ?? null,
                'nom_postnom'          => $nom_postnom,
                'genre'                => $sexe,
                'date_naissance'       => $date_naissance,
                'domaine_etude'        => $domaine_etude,
                'pays'                 => $pays,
                'email'                => $email,
                'niveau_initiation'    => $niveau_initiation,
                'motivation'           => $motivation,
                'ou_connu'             => $ou_connu,
                'nationalite'          => $nationalite,
                // 'ville'                => $pays['ville'],
                'phone_number'         => $phone,
                'inviter_nom'          => $inviter_nom,
                'inviter_phone'        => $inviter_phone,
                'adresse'              => $adresse,
                'pswd'                 => password_hash($pswd, PASSWORD_ARGON2I),
                'status'               => ARRAY_STATUS_MEMBER[1],
            ];
            
            if (!empty($_FILES['photo_file']['name']))
            {
                $file = $_FILES['photo_file'];
                $filename = $file['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
                // Verif erreur d'upload
                if ($file['error'] !== UPLOAD_ERR_OK)
                {
                    Session::setFlash('error', "Erreur lors de l'envoi du document");
                    $this->view('membre/integration', $data);
                    return;
                }
                // verif mime reel
                $mime = mime_content_type($file['tmp_name']);
                if (!in_array($mime, $allowedTypes))
                {
                    Session::setFlash('error', "Format du fichier non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('membre/integration', $data);
                    return;
                }

                $pathDossier = $this->EnseignementModel->cheminDossierPdf($membreId, "avatar");
                $nomFichier = $membreId .'.'. $ext;
                $fichierPath = $pathDossier ."/". $nomFichier;
                $uploadPath = BASE_PATH . $fichierPath;

                if(!is_dir($pathDossier)) {
                    if(!mkdir($pathDossier, 0777, true)) 
                    {
                        Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                        $this->view('membre/integration',  $data);
                        return;
                    }
                }

                if (move_uploaded_file($file['tmp_name'], $uploadPath))
                {
                    if(file_exists($uploadPath) && filesize($uploadPath) > 0) 
                    {
                        $dataAddMembre['member_id']     = $membreId;
                        $dataAddMembre['path_profile']  = $fichierPath;
                        $resultUpload = true;                   
                    }

                } else {
                    Session::setFlash('error', "Impossible d'enregistrer le document.");
                    $this->view('membre/integration', ['data' => $data]);
                    return;
                }
            } elseif (!empty($_SESSION['lobola_integration_temp_photo']['path']) && is_file($_SESSION['lobola_integration_temp_photo']['path'])) {
                $tempPhoto = $_SESSION['lobola_integration_temp_photo'];
                $extension = preg_replace('/[^a-z0-9]/i', '', (string) ($tempPhoto['extension'] ?? 'jpg'));
                $pathDossier = $this->EnseignementModel->cheminDossierPdf($membreId, "avatar");
                $nomFichier = $membreId . '.' . $extension;
                $fichierPath = $pathDossier . "/" . $nomFichier;
                $uploadPath = BASE_PATH . $fichierPath;

                if (!is_dir($pathDossier) && !mkdir($pathDossier, 0777, true)) {
                    Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                    $this->view('membre/integration', $data);
                    return;
                }

                if (copy($tempPhoto['path'], $uploadPath)) {
                    $dataAddMembre['member_id'] = $membreId;
                    $dataAddMembre['path_profile'] = $fichierPath;
                    $resultUpload = true;
                }
            }

            if($resultUpload || !empty($_FILES['photo_file']['name']))
            {
                if($this->MembreModel->insert($dataAddMembre))
                {
                    if (!empty($_SESSION['lobola_integration_temp_photo']['path']) && is_file($_SESSION['lobola_integration_temp_photo']['path'])) {
                        @unlink($_SESSION['lobola_integration_temp_photo']['path']);
                    }
                    unset($_SESSION['lobola_integration_temp_photo']);
                    // Ne pas invalider le token après la première utilisation.
                    // Le lien d'invitation reste valide pendant sa durée d'expiration (7 jours).

                    Session::setFlash('success', "Votre demande d'intégration a été enregistrée avec succès.");
                    Utils::redirect('attitgt/'. $membreId);
                }
                else {
                    Session::setFlash('error', "Une erreur est survenue lors de l'enregistrement de votre engagement. Veuillez réessayez plutard.");
                    $this->view('membre/integration',  $data);
                    return;
                }
            }
        
        }

        $this->view('membre/integration', $data);
    }

    public function integrations()
    {
        $data = [
            'title' => 'Nous ne prenons plus d\'integration',
            'description' => 'Nous ne prenons plus d\'integration',
        ];

        $this->view('membre/integrations', $data);
    }

    public function attitgt($membreId)
    {   
        $Membre = $this->MembreModel->findByMemberId($membreId);
        if(!$Membre) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[2]) {
            Utils::redirect('/');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[4]) {
            Utils::redirect('../itgtrjt/'. $membreId);
            return;
        }
        if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[2]) {
            Utils::redirect('../rjtd/'. $membreId);
            return;
        }
        $data = [
            'title' => 'Attente d\'approbation',
            'description' => 'Attente d\'approbation de votre intégration',
            'membre' => $Membre,
        ];

        $this->view('membre/attitgt', $data);
    }

    public function itgtrjt($membreId)
    {   
        $Membre = $this->MembreModel->findByMemberId($membreId);
        $RaisonRejet = $this->ActionsRaisonsModel->find($membreId, ARRAY_ACTIONS_RAISONS[0]);

        $heureTest = Utils::addHours($RaisonRejet->created_at, 48);
        $now = date('Y-m-d H:i:s');
        if($now > $heureTest) 
        {
            if($this->MembreModel->delete($Membre->member_id)) Utils::redirect('../integration');
        }
        if(!$Membre && !$RaisonRejet) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[1]) {
            Utils::redirect('../attitgt/'. $membreId);
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[2]) {
            Utils::redirect('/');
            return;
        }
        $data = [
            'title' => 'Intégration rejétée',
            'description' => 'Demande de votre intégration rejétée',
            'membre' => $Membre,
            'RaisonRejet' => $RaisonRejet,
        ];

        $this->view('membre/itgtrjt', $data);
    }

    public function rjtdmdf($membreId)
    {
        $Membre = $this->MembreModel->findByMemberId($membreId);
        $RaisonRejet = $this->ActionsRaisonsModel->find($membreId, ARRAY_ACTIONS_RAISONS[0]);

        $heureTest = Utils::addHours($RaisonRejet->created_at, 48);
        $now = date('Y-m-d H:i:s');
        if($now > $heureTest) 
        {
            if($this->MembreModel->delete($Membre->member_id)) Utils::redirect('../integration');
        }
        if(!$Membre && !$RaisonRejet) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[1]) {
            Utils::redirect('../attitgt/'. $membreId);
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[2]) {
            Utils::redirect('/');
            return;
        }
        $data = [
            'title' => 'Modification des informations incorrectes',
            'description' => 'Votre demande d\'engagement a été rejétée',
            'membre' => $Membre,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_rjtdmdf']))
        {
            $nom_postnom = Utils::sanitize(trim($_POST['nom_postnom'] ?? ''));
            $sexe = Utils::sanitize(trim($_POST['sexe'] ?? ''));
            $date_naissance = Utils::sanitize(trim($_POST['date_naissance'] ?? ''));
            $domaine_etude = Utils::sanitize(trim($_POST['domaine_etude'] ?? ''));
            $nationalite = Utils::sanitize(trim($_POST['nationalite'] ?? ''));
            $email = filter_var(Utils::sanitize(trim($_POST['email'] ?? '')), FILTER_SANITIZE_EMAIL);
            $niveau_initiation = Utils::sanitize(trim($_POST['niveau_initiation'] ?? ''));
            $motivation = Utils::sanitize(trim($_POST['motivation'] ?? ''));
            $ville = Utils::sanitize(trim($_POST['ville'] ?? ''));
            $phone = Utils::sanitize(trim($_POST['phone'] ?? ''));
            $adresse = Utils::sanitize(trim($_POST['adresse'] ?? ''));

            if(!$nom_postnom || !$sexe || !$date_naissance || !$domaine_etude || !$nationalite || !$email || !$niveau_initiation || !$motivation || !$ville || !$phone || !$adresse)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('membre/integration',  $data);
                return;
            }

            if(!in_array($sexe, ARRAY_TYPE_SEXE)) 
            {
                Session::setFlash('error', "Entrée correctement le sexe.");
                $this->view('membre/integration',  $data);
                return;
            }
            if(!in_array($niveau_initiation, ARRAY_TYPE_NIVEAU_INITIATION)) 
            {
                Session::setFlash('error', "Entrée correctement le niveau d'initiation.");
                $this->view('membre/integration',  $data);
                return;
            }

            if($date_naissance >= date('Y-m-d')) 
            {
                Session::setFlash('error', "La date de naissance n'est pas valide.");
                $this->view('membre/integration',  $data);
                return;
            }
            if(!filter_var($email, FILTER_VALIDATE_EMAIL)) 
            {
                Session::setFlash('error', "L'adresse email n'est pas valide.");
                $this->view('membre/integration',  $data);
                return;
            }
            if(!str_contains($phone, '+'))
            {
                Session::setFlash('error', "Entrée un numéro de téléphone en commençant par l'indicatif de votre pays. Ex: +243");
                $this->view('membre/integration', $data);
                return;
            }

            $submitted_data = [  
                'nom_postnom'          => $nom_postnom,
                'genre'                => $sexe,
                'date_naissance'       => $date_naissance,
                'domaine_etude'        => $domaine_etude,
                'nationalite'          => $nationalite,
                'email'                => $email,
                'niveau_initiation'    => $niveau_initiation,
                'motivation'           => $motivation,
                'ville'                => $ville,
                'phone_number'         => $phone,
                'adresse'              => $adresse,
                'status'               => ARRAY_STATUS_MEMBER[1],
                'member_id'            => $membreId,
            ];
            $dataUpdateAction = [
                'status' => ARRAY_ACTIONS_RAISONS_STATUS[0], 
                'action_id' => $RaisonRejet->action_id
            ];
            
            if (!empty($_FILES['photo_file']['name']))
            {
                $file = $_FILES['photo_file'];
                $filename = $file['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
                // Verif erreur d'upload
                if ($file['error'] !== UPLOAD_ERR_OK)
                {
                    Session::setFlash('error', "Erreur lors de l'envoi du document");
                    $this->view('membre/integration', $data);
                    return;
                }
                // verif mime reel
                $mime = mime_content_type($file['tmp_name']);
                if (!in_array($mime, $allowedTypes))
                {
                    Session::setFlash('error', "Format du fichier non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('membre/integration', $data);
                    return;
                }

                $pathDossier = $this->EnseignementModel->cheminDossierPdf($membreId, "avatar");
                $nomFichier = $membreId .'.'. $ext;
                $fichierPath = $pathDossier ."/". $nomFichier;
                $uploadPath = BASE_PATH . $fichierPath;

                if(!is_dir($pathDossier)) {
                    if(!mkdir($pathDossier, 0777, true)) 
                    {
                        Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                        $this->view('membre/integration',  $data);
                        return;
                    }
                }

                if (move_uploaded_file($file['tmp_name'], $uploadPath))
                {
                    if(file_exists($uploadPath) && filesize($uploadPath) > 0) 
                    {
                        $this->MembreModel->update([
                            'path_profile' => $fichierPath,
                            'member_id' => $membreId
                        ], 'member_id');        
                    }

                } else {
                    Session::setFlash('error', "Impossible d'enregistrer le document.");
                    $this->view('membre/integration', ['data' => $data]);
                    return;
                }
            }

            if($this->MembreModel->update($submitted_data, 'member_id') && $this->ActionsRaisonsModel->update($dataUpdateAction))
            {
                Session::setFlash('success', "Votre demande de réintégration a été envoyée avec succès.");
                Utils::redirect('../attitgt/'. $membreId);
            }
            else {
                Session::setFlash('error', "Une erreur est survenue lors de l'enregistrement de votre engagement. Veuillez réessayez plutard.");
                $this->view('membre/integration',  $data);
                return;
            }
            
        
        }

        $this->view('membre/rjtdmdf', $data);
    }

    public function engagement($membreId) 
    {
        Auth::requireLogin('membre');

        $Membre = $this->MembreModel->findByMemberId($membreId);
        if(!$Membre) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[1]) {
            Utils::redirect('../attitgt/'. $membreId);
            return;
        }
        if($Membre->engagement_id && $Membre->statut_engagement !== ARRAY_STATUS_ENGAGEMENT[2]) {
            Utils::redirect('../attente/'. $membreId);
            return;
        }
        if($Membre->niveau_initiation !== ARRAY_TYPE_NIVEAU_INITIATION[3]) {
            Utils::redirect('../profile/'. $membreId);
            return;
        }

        $data = [
            'title' => 'Engagement',
            'description' => 'Formulaire d\'engagement à la communauté Lobola',
            'Membre' => $Membre,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['c_lobola_engagement']))
        {
            $montant = (int) Utils::sanitize(trim($_POST['montant'] ?? ''));
            $modalite_engagement = Utils::sanitize(trim($_POST['modalite_engagement'] ?? ''));
            $devise = Utils::sanitize(trim($_POST['devise'] ?? ''));

            if(!$montant || !$modalite_engagement || !$devise)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('membre/engagement',  $data);
                return;
            }

            if(!in_array($modalite_engagement, ARRAY_TYPE_ENGAGEMENT)) 
            {
                Session::setFlash('error', "Entrée correctement la modalité d'engagement.");
                $this->view('membre/engagement',  $data);
                return;
            }

            if(!in_array($devise, ARRAY_TYPE_DEVISE)) 
            {
                Session::setFlash('error', "Entrée correctement la devise.");
                $this->view('membre/engagement',  $data);
                return;
            }

            if($montant < 10) 
            {
                Session::setFlash('error', "Le montant de l'engagement doit être au minimum de 10 $devise.");
                $this->view('membre/engagement',  $data);
                return;
            }

            $date_expiration = Utils::getExpiryDateEngagement();

            $dataUpdateMembre = [
                'status' => ARRAY_STATUS_MEMBER[0], // attente_integration
                'member_id' => $membreId
            ];

            $dataAddEngagement = [
                'montant'              => $montant,
                'modalite_engagement'  => $modalite_engagement,
                'date_expiration'      => $date_expiration,
                'devise'               => $devise
            ];

            if (!empty($_FILES['engagement_file']['name']))
            {
                $file = $_FILES['engagement_file'];
                $filename = $file['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $allowedTypes = [
                    'application/pdf',
                    'application/x-pdf',
                    'application/acrobat',
                    'applications/vnd.pdf',
                    'text/pdf',
                    'text/x-pdf',    
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/msword'
                ];
                // Verif erreur d'upload
                if ($file['error'] !== UPLOAD_ERR_OK)
                {
                    Session::setFlash('error', "Erreur lors de l'envoi du document");
                    $this->view('membre/engagement', $data);
                    return;
                }
                // verif mime reel
                $mime = mime_content_type($file['tmp_name']);
                if (!in_array($mime, $allowedTypes))
                {
                    Session::setFlash('error', "Format du fichier non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('membre/engagement', $data);
                    return;
                }

                $engagementId = Utils::generateUuidV4();
                $pathDossier = $this->EnseignementModel->cheminDossierPdf($membreId, "engagement");
                $nomFichier = $this->EnseignementModel->generteNomFichierPdf($membreId, $ext);
                $fichierPath = $pathDossier ."/". $nomFichier;
                $uploadPath = BASE_PATH . $fichierPath;
                $pathFileEnc = $fichierPath .".enc";
                $doc_header_type = ARRAY_DOC_HEADER_TYPE[$ext] ?? 'application/octet-stream';

                if(!is_dir($pathDossier)) {
                    if(!mkdir($pathDossier, 0777, true)) 
                    {
                        Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                        $this->view('membre/engagement',  $data);
                        return;
                    }
                }

                if (move_uploaded_file($file['tmp_name'], $uploadPath))
                {
                    if(file_exists($uploadPath) && filesize($uploadPath) > 0) 
                    {
                        $resultUpload1 = $this->MembreModel->chiffreePdf($uploadPath, $pathFileEnc, CLEF_CHIFFRAGE_FILE);

                        if ($resultUpload1 === true)
                        {
                            $dataAddEngagement['engagement_id']         = $engagementId;
                            $dataAddEngagement['member_id']             = $membreId;
                            $dataAddEngagement['document_path']         = $pathFileEnc;
                            $dataAddEngagement['document_ext']          = $ext;
                            $dataAddEngagement['document_header_type']  = $doc_header_type;
                            unlink($uploadPath);
                            $resultUpload1 = true;
                        }
                        else {
                            Session::setFlash('error', "Impossible d'enregistrer le document.");
                            $this->view('membre/engagement', ['data' => $data]);
                            return;
                        }
                    }

                } else {
                    Session::setFlash('error', "Impossible d'enregistrer le document.");
                    $this->view('membre/engagement', ['data' => $data]);
                    return;
                }
            }

            if($resultUpload1 && $this->MembreModel->update($dataUpdateMembre, 'member_id'))
            {
                if($Membre->engagement_id === null) {
                    if($this->EngagementModel->insert($dataAddEngagement))
                    {
                        Session::setFlash('success', "Engagement enregistré avec succès. Vous serez contacté pour la suite du processus.");
                        Utils::redirect('../attente/'. $membreId);
                    }
                }
                else {
                    $dataAddEngagementUpdate = [
                        'engagement_id'        => $Membre->engagement_id,
                        'montant'              => $montant,
                        'modalite_engagement'  => $modalite_engagement,
                        'document_path'         => $pathFileEnc,
                        'document_ext'          => $ext,
                        'document_header_type'  => $doc_header_type,
                        'date_expiration'      => $date_expiration,
                        'devise'               => $devise,
                        'statut'               => ARRAY_STATUS_ENGAGEMENT[1],
                    ];
                    if($this->EngagementModel->update($dataAddEngagementUpdate, 'engagement_id'))
                    {
                        Session::setFlash('success', "Engagement mis à jour avec succès. Vous serez contacté pour la suite du processus.");
                        Utils::redirect('../attente/'. $membreId);
                    }
                }
            }
            else {
                Session::setFlash('error', "Une erreur est survenue lors de l'enregistrement de votre engagement. Veuillez réessayez plutard.");
                $this->view('membre/engagement',  $data);
                return;
            }
        
        }

        $this->view('membre/engagement', $data);
    }
    
    public function paiement($membreId) 
    {
        Auth::requireLogin('membre');
        $cacheKey = 'membre_connexion';

        $Membre = $this->MembreModel->findByMemberId($membreId);
        $paiement = $this->PaymentModel->getPayment($Membre->member_id, $Membre->engagement_id);

        if(!$Membre) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[1]) {
            Utils::redirect('../attitgt/'. $membreId);
            return;
        }
        if(!$Membre->engagement_id && $Membre->status !== ARRAY_STATUS_MEMBER[0]) {
            Utils::redirect('../profile/'. $membreId);
            return;
        }
        if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[2])
        {
            Utils::redirect('../rjtd/'. $membreId);
            return;
        }
        if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[0] && $paiement && $paiement->payment_status === ARRAY_PAYMENT_STATUS[1])
        {
            Session::destroy();
            Cache::delete('membre_connexion');
            Cache::set($cacheKey, $Membre);
            Session::set('membre', $Membre);
            Session::setFlash('success', "Votre engagement a été validé. Bienvenue aux enseignements avancés nommés : BOLOKELE.");
            Utils::redirect('../profile/'. $membreId);
            return;
        }
        
        Utils::redirect('pay/afrik_pay/'. $membreId);  
        
        $data = [
            'title' => 'Effectuer le paiement de l\'engagement',
            'description' => 'Veuillez effectuer le paiement de votre engagement pour finaliser votre intégration à la communauté Lobola.',
            'membre' => $Membre,
            'paiement' => $paiement,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_upload_payment_proof']))
        {
            $payID = Utils::generateUuidV4();
            $paymentProchain = date('Y-m-d', strtotime("+". Utils::getMonthsNumber($Membre->modalite_engagement) ." months"));

            $dataAddPayement = [
                'pay_id' => $payID,
                'member_id' => $membreId,
                'engagement_id' => $Membre->engagement_id,
                'amount' => Utils::getMonthsNumber($Membre->modalite_engagement) * $Membre->montant,
                'devise' => $Membre->devise,
                'payment_status' => ARRAY_PAYMENT_STATUS[0],
                'payment_prochain' => $paymentProchain,
            ];

            if (!empty($_FILES['photo_file']['name']))
            {
                $file = $_FILES['photo_file'];
                $filename = $file['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
                // Verif erreur d'upload
                if ($file['error'] !== UPLOAD_ERR_OK)
                {
                    Session::setFlash('error', "Erreur lors de l'envoi du document");
                    $this->view('membre/paiement', $data);
                    return;
                }
                // verif mime reel
                $mime = mime_content_type($file['tmp_name']);
                if (!in_array($mime, $allowedTypes))
                {
                    Session::setFlash('error', "Format du fichier non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('membre/paiement', $data);
                    return;
                }

                $pathDossier = $this->EnseignementModel->cheminDossierPdf($membreId, "engagement");
                $nomFichier = "preuve_paiement_" . $membreId .'.'. $ext;
                $fichierPath = $pathDossier ."/". $nomFichier;
                $uploadPath = BASE_PATH . $fichierPath;

                if(!is_dir($pathDossier)) {
                    if(!mkdir($pathDossier, 0777, true)) 
                    {
                        Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                        $this->view('membre/paiement',  $data);
                        return;
                    }
                }

                if (move_uploaded_file($file['tmp_name'], $uploadPath))
                {
                    if(file_exists($uploadPath) && filesize($uploadPath) > 0) 
                    {
                        $dataAddPaie = [
                            'member_id' => $membreId,
                            'preuve_paiement' => $fichierPath,
                        ];
                        if($this->EngagementModel->update($dataAddPaie, 'member_id') 
                            && $this->PaymentModel->insert($dataAddPayement))
                        {
                            Session::setFlash('success', "Preuve de paiement téléchargée avec succès. Votre paiement sera vérifié par les administrateurs et vous serez informé de la suite du processus.");
                            Utils::redirect('../attente/'. $membreId);
                        }
                        else {
                            Session::setFlash('error', "Une erreur est survenue lors de l'enregistrement de votre preuve de paiement. Veuillez réessayez plutard.");
                            $this->view('membre/paiement',  $data);
                            return;
                        }                 
                    }

                } else {
                    Session::setFlash('error', "Impossible d'enregistrer le document.");
                    $this->view('membre/paiement', ['data' => $data]);
                    return;
                }
            }
             else {
                Session::setFlash('error', "Veuillez sélectionner un fichier à télécharger.");
                $this->view('membre/paiement', $data);
                return;
            }
        }

        $this->view('membre/paiement', $data);
    }
    
    public function repaiement($membreId) 
    {
        Auth::requireLogin('membre');
        $cacheKey = 'membre_connexion';

        $Membre = $this->MembreModel->findByMemberId($membreId);
        $paiement = $this->PaymentModel->getPayment($Membre->member_id, $Membre->engagement_id);

        if(!$Membre || !$paiement) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[1]) {
            Utils::redirect('../attitgt/'. $membreId);
            return;
        }
        if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[2])
        {
            Utils::redirect('../rjtd/'. $membreId);
            return;
        }
        // if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[0] && $paiement && $paiement->payment_status === ARRAY_PAYMENT_STATUS[1])
        // {
        //     Session::setFlash('success', "Votre engagement a été validé. Bienvenue aux enseignements avancés nommés : BOLOKELE.");
        //     Session::destroy();
        //     Cache::delete('membre_connexion');
        //     Cache::set($cacheKey, $Membre);
        //     Session::set('membre', $Membre);
        //     Utils::redirect('../profile/'. $membreId);
        //     return;
        // }
        
        $data = [
            'title' => 'Effectuer le paiement de l\'engagement',
            'description' => 'Veuillez effectuer le paiement de votre engagement pour finaliser votre intégration à la communauté Lobola.',
            'membre' => $Membre,
            'paiement' => $paiement,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_upload_payment_proof']))
        {
            $payID = Utils::generateUuidV4();
            $date = new DateTime($paiement->payment_prochain);
            $date->modify("+". Utils::getMonthsNumber($Membre->modalite_engagement) ." months");
            $paymentProchain = $date->format('Y-m-d');

            $dataAddPayement = [
                'pay_id' => $payID,
                'member_id' => $membreId,
                'engagement_id' => $Membre->engagement_id,
                'amount' => Utils::getMonthsNumber($Membre->modalite_engagement) * $Membre->montant,
                'devise' => $Membre->devise,
                'payment_status' => ARRAY_PAYMENT_STATUS[0],
                'payment_date' => $paiement->payment_prochain,
                'payment_prochain' => $paymentProchain,
            ];

            if (!empty($_FILES['photo_file']['name']))
            {
                $file = $_FILES['photo_file'];
                $filename = $file['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
                // Verif erreur d'upload
                if ($file['error'] !== UPLOAD_ERR_OK)
                {
                    Session::setFlash('error', "Erreur lors de l'envoi du document");
                    $this->view('membre/paiement', $data);
                    return;
                }
                // verif mime reel
                $mime = mime_content_type($file['tmp_name']);
                if (!in_array($mime, $allowedTypes))
                {
                    Session::setFlash('error', "Format du fichier non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('membre/paiement', $data);
                    return;
                }

                $pathDossier = $this->EnseignementModel->cheminDossierPdf($membreId, "engagement");
                $nomFichier = "preuve_paiement_" . $membreId .'.'. $ext;
                $fichierPath = $pathDossier ."/". $nomFichier;
                $uploadPath = BASE_PATH . $fichierPath;

                if(!is_dir($pathDossier)) {
                    if(!mkdir($pathDossier, 0777, true)) 
                    {
                        Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                        $this->view('membre/paiement',  $data);
                        return;
                    }
                }

                if (move_uploaded_file($file['tmp_name'], $uploadPath))
                {
                    if(file_exists($uploadPath) && filesize($uploadPath) > 0) 
                    {
                        $dataAddPaie = [
                            'member_id' => $membreId,
                            'preuve_paiement' => $fichierPath,
                        ];
                        if($this->EngagementModel->update($dataAddPaie, 'member_id') 
                            && $this->PaymentModel->insert($dataAddPayement))
                        {
                            Session::setFlash('success', "Preuve de paiement téléchargée avec succès. Votre paiement sera vérifié par les administrateurs et vous serez informé de la suite du processus.");
                            Utils::redirect('../profile/'. $membreId);
                        }
                        else {
                            Session::setFlash('error', "Une erreur est survenue lors de l'enregistrement de votre preuve de paiement. Veuillez réessayez plutard.");
                            $this->view('membre/paiement',  $data);
                            return;
                        }                 
                    }

                } else {
                    Session::setFlash('error', "Impossible d'enregistrer le document.");
                    $this->view('membre/paiement', ['data' => $data]);
                    return;
                }
            }
             else {
                Session::setFlash('error', "Veuillez sélectionner un fichier à télécharger.");
                $this->view('membre/paiement', $data);
                return;
            }
        }

        $this->view('membre/repaiement', $data);
    }
    
    public function eg_pay($membreId) 
    {
        Auth::requireLogin('membre');

        $Membre = $this->MembreModel->findByMemberId($membreId);
        if(!$Membre) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[1]) {
            Utils::redirect('../attitgt/'. $membreId);
            return;
        }
        if(!$Membre->engagement_id && $Membre->status !== ARRAY_STATUS_MEMBER[0]) {
            Utils::redirect('../profile/'. $membreId);
            return;
        }
        if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[2])
        {
            Utils::redirect('../rjtd/'. $membreId);
            return;
        }
        if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[1])
        {
            // Utils::redirect('../profile/'. $membreId);
            // return;
        }
        
        $data = [
            'title' => 'Effectuer le paiement de l\'engagement',
            'description' => 'Lorem jfvbjfbrfbhrfvbhkrfbhk rvirvjrljlrrjrjl zfeuhzuz',
            'membre' => $Membre,
        ];

        $this->view('membre/eg_pay', $data);
    }
    
    public function attente($membreId) 
    {
        Auth::requireLogin('membre');
        $cacheKey = 'membre_connexion';

        $Membre = $this->MembreModel->findByMemberId($membreId);
        $paiement = $this->PaymentModel->getPayment($Membre->member_id, $Membre->engagement_id);
        
        if(!$Membre) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status === ARRAY_STATUS_MEMBER[1]) {
            Utils::redirect('../attitgt/'. $membreId);
            return;
        }
        if(!$Membre->engagement_id && $Membre->status !== ARRAY_STATUS_MEMBER[0]) {
            Utils::redirect('../profile/'. $membreId);
            return;
        }
        // if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[2])
        // {
        //     Utils::redirect('../rjtd/'. $membreId);
        //     return;
        // }         
        if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[0] && $paiement && $paiement->payment_status === ARRAY_PAYMENT_STATUS[1])
        {
            Session::destroy();
            Cache::delete('membre_connexion');
            Cache::set($cacheKey, $Membre);
            Session::set('membre', $Membre);
            Session::setFlash('success', "Votre engagement a été validé. Bienvenue aux enseignements avancés nommés : BOLOKELE.");
            Utils::redirect('../profile/'. $membreId);
            return;
        }
        
        $data = [
            'title' => 'En attente d\'engagement',
            'description' => 'Les administrateurs de la communauté sont en train de vérifier votre engagement. Vous serez informé de la suite du processus.',
            'Membre' => $Membre,
            'paiement' => $paiement,
        ];

        $this->view('membre/attente', $data);
    }

    public function rjtd($membreId) 
    {

        $Membre = $this->MembreModel->findByMemberId($membreId);
        if(!$Membre) {
            Utils::redirect('/membre/integration');
            return;
        }

        if($Membre->status === ARRAY_STATUS_MEMBER[2]) {
            Utils::redirect('/');
            return;
        }

        if($Membre->statut_engagement !== ARRAY_STATUS_ENGAGEMENT[2])
        {
            Utils::redirect('../attente/'. $membreId);
            return;
        }
        
        $data = [
            'title' => 'Engagement Rejeté',
            'description' => 'Votre engagement a été rejeté. Vous pouvez contacter les administrateurs pour plus d\'informations ou tenter de soumettre un nouvel engagement après 30 jours.',
            'Membre' => $Membre,
        ];

        $this->view('membre/rjtd', $data);
    }

    public function updt_pswd($membreId) 
    {
        $Membre = $this->MembreModel->findByMemberId($membreId);
        
        if(!$Membre) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status !== ARRAY_STATUS_MEMBER[5]) {
            Utils::redirect('../integration');
            return;
        }
        $data = [
            'title' => 'Mise à jour du mot de passe',
            'description' => 'Mise à jour du mot de passe',
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_updt_pswd']))
        {
            $pswd = Utils::sanitize(trim($_POST['pswd'] ?? ''));
            $confirm_pswd = Utils::sanitize(trim($_POST['confirm_pswd'] ?? ''));

            if(!$pswd || !$confirm_pswd)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('membre/updt_pswd',  $data);
                return;
            }
            
            if(strlen($pswd) < 8 || strlen($confirm_pswd) < 8)
            {
                Session::setFlash('error', 'Le mot de passe doit contenir au moins 8 caractères.');
                $this->view('membre/updt_pswd',  $data);
                return;
            }

            if($pswd !== $confirm_pswd)
            {
                Session::setFlash('error', 'Les mots de passe ne correspondent pas.');
                $this->view('membre/updt_pswd',  $data);
                return;
            }

            $hashedPassword = password_hash($pswd, PASSWORD_ARGON2I);

            $dataUpdateMembre = [
                'pswd' => $hashedPassword,
                'status' => ARRAY_STATUS_MEMBER[2], // active
                'member_id' => $membreId
            ];

            if($this->MembreModel->update($dataUpdateMembre, 'member_id'))
            {
                $MembreLog = $this->MembreModel->findByMemberId($membreId);
                Session::set('membre', $MembreLog);
                Session::setFlash('success', 'Mot de passe mis à jour avec succès.');
                Utils::redirect('../profile/'. $membreId);
            }
            else {
                Session::setFlash('error', "Une erreur est survenue lors de la mise à jour du mot de passe. Veuillez réessayez plutard.");
                $this->view('membre/updt_pswd',  $data);
                return;
            }
        
        }

        $this->view('membre/updt_pswd', $data);
    }

    public function profile($membreId)
    {
        Auth::requireLogin('membre');

        $Membre = $this->MembreModel->findByMemberId($membreId);
        $paiement = $this->PaymentModel->getPayment($Membre->member_id, $Membre->engagement_id);
        
        if(!$Membre) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status !== ARRAY_STATUS_MEMBER[2]) {
            if($Membre->status !== ARRAY_STATUS_MEMBER[0]) {
                if($Membre->status !== ARRAY_STATUS_MEMBER[6]) {
                    Utils::redirect('../integration');
                    return;
                }
            }
        }

        $allSessions = $this->SessionModel->all();
        $lastSession = $this->SessionModel->latest();
        $inSession = Helper::isTodayInSession($lastSession->date_debut, $lastSession->date_fin);
        $evaluationSpirituel = $this->MembreModel->getMemberProgress($membreId, $lastSession->session_id);
        $invitedMembers = $this->MembreModel->allWhere('invited_by', $membreId, 'created_at', 'DESC');
        $scoreSessions = $this->MembreModel->getFinishedSessionsProgressByMember($allSessions, $membreId);

        $inviteLink = null;
        $existingToken = $this->TokensModel->findByIdObj($Membre->member_id, ARRAY_ACTIONS_TOKEN[0]);

        if($existingToken && !Utils::isTokenExpired($existingToken->expired_at))
        {
            $inviteLink = SITE_URL . '/membre/integration?invite=' . $Membre->member_id . '&tk=' . $existingToken->token;
        } 
        else {
            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_generate_invite']))
            {
                $tokenId = Utils::generateUuidV4();
                $token = Utils::generateToken();
                $expiryDate = Utils::getExpiryDateToken('Y-m-d H:i:s', 168);

                $dataAddToken = [
                    'token_id'      => $tokenId,
                    'user_id'       => $membreId,
                    'objectif'      => ARRAY_ACTIONS_TOKEN[0],
                    'token'         => $token,
                    'status'        => ARRAY_STATUS_TOKEN[1],
                    'expired_at'    => $expiryDate,
                ];

                if($this->TokensModel->insert($dataAddToken))
                {
                    $inviteLink = SITE_URL . '/membre/integration?invite=' . $Membre->member_id . '&tk=' . $token;
                    Session::setFlash('success', 'Lien d’invitation prêt à être partagé.');
                }
                else
                {
                    Session::setFlash('error', 'Impossible de générer le lien d’invitation pour le moment.');
                }
                
            }
        }

        $data = [
            'title' => 'Profil de '. $Membre->nom_postnom,
            'description' => 'Mon Profil',
            'Membre' => $Membre,
            'paiement' => $paiement,
            'evaluationSpirituel' => $evaluationSpirituel,
            'inSession' => $inSession,
            'scoreSessions' => $scoreSessions,
            'lastSession' => $lastSession,
            'inviteLink' => $inviteLink,
            'invitedMembers' => $invitedMembers,
        ];
        
        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_expt_fiche']))
        {
            $this->PdfModel->generateMemberProfile($Membre);
        }

        $this->view('membre/profile', $data);
    }

    public function profile_edit($membreId)
    {
        Auth::requireLogin('membre');

        $Membre = $this->MembreModel->findByMemberId($membreId);
        if(!$Membre) {
            Utils::redirect('../integration');
            return;
        }
        if($Membre->status !== ARRAY_STATUS_MEMBER[2]) {
            if($Membre->status !== ARRAY_STATUS_MEMBER[0]) {
                Utils::redirect('../integration');
                return;
            }
        }

        $api = "XVoKJAQeFRoiP09SI9Ka8jCkXI3f6Nqdq6UNPwai";

        $allPays = $this->PaysModel->getPays();
        $villes = $this->VillesModel->all();

        $dbNationalite = [];
        $dbPays = [];
        $dbVille = [];

        foreach ($allPays as $allPay) 
        {
            $dbNationalite[] = $allPay->nationalite;
            $dbPays[] = $allPay->pays;
        }
        foreach ($villes as $allPay) 
        {
            $dbVille[] = $allPay->ville;
        }

        $data = [
            'title' => 'Modifier le profil de '. $Membre->nom_postnom,
            'description' => 'Modifier mon Profil',
            'Membre' => $Membre,
            'allPays' => $allPays,
            'villes' => $villes,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['c_lobola_membre_edit']))
        {
            $autre_nom = Utils::sanitize(trim($_POST['autre_nom'] ?? null));
            $genre = Utils::sanitize(trim($_POST['genre'] ?? ''));
            $domaine_etude = Utils::sanitize(trim($_POST['domaine_etude'] ?? ''));
            $nationalite = Utils::sanitize(trim($_POST['nationalite'] ?? ''));
            $pays = Utils::sanitize(trim($_POST['pays'] ?? ''));
            $ville = Utils::sanitize(trim($_POST['ville'] ?? ''));
            $adresse = Utils::sanitize(trim($_POST['adresse'] ?? ''));
            $phone = Utils::sanitize(trim($_POST['phone'] ?? ''));

            if($genre === '' OR $domaine_etude === '' OR $adresse === '' OR $phone === '')
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('membre/profile_edit',  $data);
                return;
            }

            if(!in_array($genre, ARRAY_TYPE_SEXE)) 
            {
                Session::setFlash('error', "Entrée correctement le sexe.");
                $this->view('membre/profile_edit',  $data);
                return;
            }
            if(!in_array($nationalite, $dbNationalite))
            {
                Session::setFlash('error', 'La nationnalité choisie n\'est pas valide.');
                $this->view('membre/profile_edit', $data);
                return;
            }
            if(!in_array($pays, $dbPays))
            {
                Session::setFlash('error', 'Le pays choisi n\'est pas valide.');
                $this->view('membre/profile_edit', $data);
                return;
            }
            if(!in_array($ville, $dbVille))
            {
                Session::setFlash('error', 'La ville choisie n\'est pas valide.');
                $this->view('membre/profile_edit', $data);
                return;
            }

            $submitted_data = [
                'autre_nom' => $autre_nom,
                'genre' => $genre,
                'domaine_etude' => $domaine_etude,
                'nationalite' => $nationalite,
                'pays' => $pays,
                'ville' => $ville,
                'adresse' => $adresse,
                'phone_number' => $phone,
            ];

            $is_identical = Utils::hasDataChanged($submitted_data, $Membre);

            if (!empty($_FILES['photo_file']['name']))
            {
                $file = $_FILES['photo_file'];
                $filename = $file['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
                // Verif erreur d'upload
                if ($file['error'] !== UPLOAD_ERR_OK)
                {
                    Session::setFlash('error', "Erreur lors de l'envoi du document");
                    $this->view('membre/profile_edit', $data);
                    return;
                }
                // verif mime reel
                $mime = mime_content_type($file['tmp_name']);
                if (!in_array($mime, $allowedTypes))
                {
                    Session::setFlash('error', "Format du fichier non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('membre/profile_edit', $data);
                    return;
                }

                $pathDossier = "storage/uploads/avatar/$membreId/";
                $nomFichierNouveau = "IMG-MEMBRE-". date('Y-m-d') ."-". date('H\hi\ms\s') .".". $ext;
                $fichierPath = $pathDossier ."/". $nomFichierNouveau;
                $uploadPath = BASE_PATH . $fichierPath;

                if(!is_dir($pathDossier)) {
                    if(!mkdir($pathDossier, 0777, true)) 
                    {
                        Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                        $this->view('membre/profile_edit',  $data);
                        return;
                    }
                }

                if (move_uploaded_file($file['tmp_name'], $uploadPath))
                {
                    $parts = explode('/', $Membre->path_profile);
                    unlink(PROFILE_PATH . "$membreId/". end($parts));

                    if(file_exists($uploadPath) && filesize($uploadPath) > 0) 
                    {
                        if($this->MembreModel->update([
                            'path_profile' => $fichierPath,
                            'member_id' => $membreId
                            ])
                        ) Session::setFlash('success', "Vous avez modifié votre photo de profil avec succès");                 
                    }

                } else {
                    Session::setFlash('error', "Impossible d'enregistrer le document.");
                    $this->view('membre/profile_edit', ['data' => $data]);
                    return;
                }
            }

            if($is_identical)
            {
                $dataUpdateMemre = [
                    'member_id' => $membreId,
                    'autre_nom' => $autre_nom,
                    'genre' => $genre,
                    'domaine_etude' => $domaine_etude,
                    'nationalite' => $nationalite,
                    'pays' => $pays,
                    'ville' => $ville,
                    'adresse' => $adresse,
                    'phone_number' => $phone,
                ]; 
                if($this->MembreModel->update($dataUpdateMemre))
                {
                    Session::setFlash('success', "Vous avez modifié vos informations avec succès");
                    Utils::redirect('../profile/'. $membreId);
                }
            }
            else {
                Utils::redirect('../profile/'. $membreId);
            }
        }

        $this->view('membre/profile_edit', $data);
    }

    public function forgot_pswd() 
    {
        $data = [
            'title' => 'Mot de passe oublié',
            'description' => 'Mot de passe oublié',
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_forgot_pswd']))
        {
            $email = Utils::sanitize(trim($_POST['email'] ?? ''));

            if(!$email)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('membre/forgot_pswd',  $data);
                return;
            }

            $Membre = $this->MembreModel->findByWhere('email', $email);
            if(!$Membre)
            {
                Session::setFlash('error', 'L\'adresse email n\'est pas correcte.');
                $this->view('membre/forgot_pswd',  $data);
                return;
            }

            if($Membre->status !== ARRAY_STATUS_MEMBER[2]) 
            {
                Session::setFlash('error', 'Le compte associé à cette adresse email n\'est pas actif.');
                $this->view('membre/forgot_pswd',  $data);
                return;
            }

            $tokenDb = $this->TokensModel->findById($Membre->member_id);
            if($tokenDb) $this->TokensModel->delete($Membre->member_id, $tokenDb->token_id);
            
            $tokenid = Utils::generateUuidV4();
            $token = Utils::generateToken(60);
            $tokenStatus = ARRAY_STATUS_TOKEN[1]; // non utilisé
            $expiryDate = Utils::getExpiryDateToken();

            $dataAddToken = [
                'token_id'      => $tokenid,
                'token'         => $token,
                'status'        => $tokenStatus,
                'expired_at'    => $expiryDate,
                'user_id'       => $Membre->member_id,
                'user_type'     => "membre",
            ];

            $dataUpdateUser = [
                'token'         => $token,
                'member_id'     => $Membre->member_id,
            ];

            if($this->TokensModel->insert($dataAddToken) && $this->MembreModel->update($dataUpdateUser))
            {
                // Envoi de l'email
                $lien_reset = SITE_URL . '/auth/uatvt/' . $Membre->member_id . '?tk=' . $tokenid;
                ob_start();
                include APP_PATH . 'templates/email/forgot_pswd.php';
                $messageBody = ob_get_clean();

                if($this->SendMailModel->sendEmail(
                    $Membre->email, 
                    'Réinitialisation de votre mot de passe - '. SITE_NAME, 
                    $messageBody
                )) 
                {
                    Session::setFlash('success', 'Un email de réinitialisation a été envoyé à votre adresse email, veuillez vérifier votre boîte de reception.');
                    Utils::redirect('../login');
                }
            }
            else {
                Session::setFlash('error', "Une erreur est survenue. Veuillez réessayez plutard.");
                $this->view('membre/forgot_pswd',  $data);
                return;
            }
        
        }

        $this->view('membre/forgot_pswd', $data);
    }
}
