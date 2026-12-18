<?php
require_once APP_PATH . 'models/Admin.php';
require_once APP_PATH . 'models/Membre.php';
require_once APP_PATH . 'models/Session.php';
require_once APP_PATH . 'models/Enseignement.php';
require_once APP_PATH . 'models/Livre.php';
require_once APP_PATH . 'models/Serie.php';
require_once APP_PATH . 'models/Enseignant.php';
require_once APP_PATH . 'models/Engagement.php';
require_once APP_PATH . 'models/Payment.php';
require_once APP_PATH . 'models/Depense.php';
require_once APP_PATH . 'models/Category.php';
require_once APP_PATH . 'models/Tokens.php';
require_once APP_PATH . 'models/ActionsRaisons.php';
require_once APP_PATH . 'models/Pdf.php';
require_once APP_PATH . 'models/HistoriqueInitiation.php';
require_once APP_PATH . 'models/Pensee.php';
require_once APP_PATH . 'helpers/SendMail.php';

class AdminController extends Controller 
{
    private $MembreModel; 
    private $EnseignementModel;
    private $LivreModel;
    private $SessionModel;
    private $SerieModel;
    private $EnseignantModel;
    private $EngagementModel;
    private $AdminModel;
    private $PaymentModel;
    private $DepenseModel;
    private $CategoryModel;
    private $TokensModel;
    private $ActionsRaisonsModel;
    private $PdfModel;
    private $HistoriqueInitiationModel;
    private $sendEmailModel;

    private $dbCategories;
    
    public function __construct()
    {   
        $this->AdminModel = new Admin();
        $this->MembreModel = new Membre();
        $this->SerieModel = new Serie();
        $this->SessionModel = new Sessions();
        $this->EnseignementModel = new Enseignement();
        $this->LivreModel = new Livre();
        $this->EnseignantModel = new Enseignant();
        $this->EngagementModel = new Engagement();
        $this->PaymentModel = new Payment();
        $this->DepenseModel = new Depense();
        $this->CategoryModel = new Category();
        $this->TokensModel = new Tokens();
        $this->ActionsRaisonsModel = new ActionsRaisons();
        $this->PdfModel = new PDF();
        $this->sendEmailModel = new SendMail();
        $this->HistoriqueInitiationModel = new HistoriqueInitiation();

        $this->dbCategories = $this->CategoryModel->all();
    }

    private function createMemberActivationLink(string $memberId, ?string $status = null): string
    {
        $tokenId = Utils::generateUuidV4();
        $token = Utils::generateToken(60);
        $database = $this->TokensModel->db;

        $database->beginTransaction();
        try {
            $revokeTokens = $database->prepare(
                "UPDATE tokens
                 SET token = NULL, status = :expired
                 WHERE user_id = :user_id
                   AND user_type = 'membre'
                   AND status = :unused"
            );
            $revokeTokens->execute([
                'expired' => ARRAY_STATUS_TOKEN[2],
                'user_id' => $memberId,
                'unused' => ARRAY_STATUS_TOKEN[1],
            ]);

            if (!$this->TokensModel->insert([
                'token_id' => $tokenId,
                'token' => $token,
                'status' => ARRAY_STATUS_TOKEN[1],
                'expired_at' => Utils::getExpiryDateToken(),
                'user_id' => $memberId,
                'user_type' => 'membre',
                'objectif' => 'auth',
            ])) {
                throw new RuntimeException('Impossible de créer le jeton d’activation du membre.');
            }

            $memberData = [
                'member_id' => $memberId,
                'token' => $token,
            ];
            if ($status !== null) {
                $memberData['status'] = $status;
            }

            if (!$this->MembreModel->update($memberData, 'member_id')) {
                throw new RuntimeException('Impossible de mettre à jour le jeton du membre.');
            }

            $database->commit();
        } catch (Throwable $exception) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $exception;
        }

        return SITE_URL . '/auth/uatvt/' . rawurlencode($memberId) . '?tk=' . rawurlencode($tokenId);
    }

    public function index()
    {
        Utils::redirect('/admin/dashboard');
    }

    public function blog()
    {
        Auth::requireLogin('admin');

        $data = [
            'title' => SITE_NAME . ' | Blog Admin',
            'description' => 'Publier un article dans le blog du sanctuaire.',
        ];

        $this->view('admin/blog', $data);
    }

    public function create_blog()
    {
        Auth::requireLogin('admin');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Utils::redirect('/admin/blog');
            return;
        }

        $type = trim($_POST['type'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');

        if ($type === '' || $title === '' || $content === '') {
            Session::setFlash('error', 'Veuillez remplir le type, le titre et le contenu du blog.');
            Utils::redirect('/admin/blog');
            return;
        }

        $storageFile = APP_PATH . '../storage/blog_posts.json';
        $posts = [];

        if (file_exists($storageFile)) {
            $existing = json_decode(file_get_contents($storageFile), true);
            $posts = is_array($existing) ? $existing : [];
        }

        $posts[] = [
            'id' => uniqid('blog_'),
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'author' => Session::get('admin')['nom'] ?? 'Administrateur',
            'role' => 'admin',
            'created_at' => date('Y-m-d H:i:s'),
            'comments' => [],
        ];

        $dir = dirname($storageFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($storageFile, json_encode($posts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        Session::setFlash('success', 'Le blog a bien été publié.');
        Utils::redirect('/blog');
    }

    public function pensees()
    {
        Auth::requireLogin('admin');
        if (empty($_SESSION['pensees_csrf'])) {
            $_SESSION['pensees_csrf'] = bin2hex(random_bytes(32));
        }

        $this->view('admin/pensees', [
            'title' => SITE_NAME . ' | Pensées',
            'csrfToken' => $_SESSION['pensees_csrf'],
            'thoughts' => (new Pensee())->allForAdmin(),
        ]);
    }

    public function ajouter_pensee()
    {
        Auth::requireLogin('admin');
        if (empty($_SESSION['pensees_csrf'])) {
            $_SESSION['pensees_csrf'] = bin2hex(random_bytes(32));
        }

        $this->view('admin/ajouter_pensee', [
            'title' => SITE_NAME . ' | Ajouter une pensée',
            'csrfToken' => $_SESSION['pensees_csrf'],
        ]);
    }

    public function modifier_pensee($thoughtId)
    {
        Auth::requireLogin('admin');
        if (!is_string($thoughtId) || !preg_match('/^[a-f0-9]{32}$/i', $thoughtId)) {
            Session::setFlash('error', 'Identifiant de pensée invalide.');
            Utils::redirect('/admin/pensees');
            return;
        }

        $model = new Pensee();
        $thought = $model->find(strtolower($thoughtId));
        if (!$thought) {
            Session::setFlash('error', 'Cette pensée est introuvable.');
            Utils::redirect('/admin/pensees');
            return;
        }

        if (empty($_SESSION['pensees_csrf'])) {
            $_SESSION['pensees_csrf'] = bin2hex(random_bytes(32));
        }

        $this->view('admin/modifier_pensee', [
            'title' => SITE_NAME . ' | Modifier une pensée',
            'csrfToken' => $_SESSION['pensees_csrf'],
            'thought' => $thought,
        ]);
    }

    public function update_pensee($thoughtId)
    {
        Auth::requireLogin('admin');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Utils::redirect('/admin/pensees');
            return;
        }

        if (!is_string($thoughtId) || !preg_match('/^[a-f0-9]{32}$/i', $thoughtId)) {
            Session::setFlash('error', 'Identifiant de pensée invalide.');
            Utils::redirect('/admin/pensees');
            return;
        }
        $thoughtId = strtolower($thoughtId);

        $providedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['pensees_csrf'] ?? '';
        if (!is_string($providedToken) || $sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
            Session::setFlash('error', 'Votre session a expiré. Veuillez réessayer.');
            Utils::redirect('/admin/modifier_pensee/' . $thoughtId);
            return;
        }

        $content = trim($_POST['content'] ?? '');
        if ($content === '' || mb_strlen($content) > 5000) {
            Session::setFlash('error', 'Le texte doit contenir entre 1 et 5 000 caractères.');
            Utils::redirect('/admin/modifier_pensee/' . $thoughtId);
            return;
        }

        try {
            if (!(new Pensee())->update($thoughtId, $content)) {
                throw new RuntimeException('La modification de la pensée a échoué.');
            }
            Session::setFlash('success', 'La pensée a bien été modifiée.');
            Utils::redirect('/admin/pensees');
        } catch (InvalidArgumentException $exception) {
            Session::setFlash('error', $exception->getMessage());
            Utils::redirect('/admin/pensees');
        } catch (Throwable $exception) {
            error_log('Erreur lors de la modification d’une pensée : ' . $exception->getMessage());
            Session::setFlash('error', 'La pensée n’a pas pu être modifiée. Veuillez réessayer.');
            Utils::redirect('/admin/modifier_pensee/' . $thoughtId);
        }
    }

    public function supprimer_pensee($thoughtId)
    {
        Auth::requireLogin('admin');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Utils::redirect('/admin/pensees');
            return;
        }

        if (!is_string($thoughtId) || !preg_match('/^[a-f0-9]{32}$/i', $thoughtId)) {
            Session::setFlash('error', 'Identifiant de pensée invalide.');
            Utils::redirect('/admin/pensees');
            return;
        }

        $providedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['pensees_csrf'] ?? '';
        if (!is_string($providedToken) || $sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
            Session::setFlash('error', 'Votre session a expiré. Veuillez réessayer.');
            Utils::redirect('/admin/pensees');
            return;
        }

        try {
            if (!(new Pensee())->delete(strtolower($thoughtId))) {
                Session::setFlash('error', 'Cette pensée est introuvable ou a déjà été supprimée.');
                Utils::redirect('/admin/pensees');
                return;
            }
            Session::setFlash('success', 'La pensée et ses interactions ont bien été supprimées.');
        } catch (Throwable $exception) {
            error_log('Erreur lors de la suppression d’une pensée : ' . $exception->getMessage());
            Session::setFlash('error', 'La pensée n’a pas pu être supprimée. Veuillez réessayer.');
        }

        Utils::redirect('/admin/pensees');
    }

    public function create_pensee()
    {
        Auth::requireLogin('admin');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Utils::redirect('/admin/pensees');
            return;
        }

        $providedToken = $_POST['csrf_token'] ?? '';
        $sessionToken = $_SESSION['pensees_csrf'] ?? '';
        if (!is_string($providedToken) || $sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
            Session::setFlash('error', 'Votre session a expiré. Veuillez réessayer.');
            Utils::redirect('/admin/pensees');
            return;
        }

        $content = trim($_POST['content'] ?? '');
        if ($content === '' || mb_strlen($content) > 5000) {
            Session::setFlash('error', 'La pensée doit contenir entre 1 et 5 000 caractères.');
            Utils::redirect('/admin/ajouter_pensee');
            return;
        }

        $admin = Session::get('admin');
        try {
            $published = (new Pensee())->create(
                (string) ($admin['admin_id'] ?? 'admin'),
                trim((string) ($admin['nom'] ?? 'Administrateur')),
                $content
            );
            if (!$published) {
                throw new RuntimeException('La publication de la pensée a échoué.');
            }
            Session::setFlash('success', 'La pensée a bien été publiée.');
            Utils::redirect('/admin/pensees');
        } catch (Throwable $exception) {
            error_log('Erreur lors de la publication d’une pensée : ' . $exception->getMessage());
            Session::setFlash('error', 'La pensée n’a pas pu être publiée. Veuillez réessayer.');
            Utils::redirect('/admin/pensees');
        }
    }
    
    public function edtpswd()
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';
        $admin = $this->AdminModel->find(Session::get('admin')['admin_id'], $cacheKey);
        if(!$admin) {
            Utils::redirect('/admin/dashboard');
            return;
        }

        $data = [];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_updt_pswd']))
        {
            $old_pswd = Utils::sanitize(trim($_POST['old_pswd'] ?? ''));
            $new_pswd = Utils::sanitize(trim($_POST['new_pswd'] ?? ''));
            $confirm_password = Utils::sanitize(trim($_POST['confirm_pswd'] ?? ''));

            if($old_pswd === '' || $new_pswd === '' || $confirm_password === '')
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('admin/edtpswd',  $data);
                return;
            }
            if(
                !Helper::lengthValidation($old_pswd, 8, 16) || 
                !Helper::lengthValidation($new_pswd, 8, 16) || 
                !Helper::lengthValidation($confirm_password, 8, 16)
            ) {
                Session::setFlash('error', "Tous les mot de passe doit être compris entre 8 à 16 caratères.");
                $this->view('admin/edtpswd',  $data);
                return;
            }
            if($old_pswd === $new_pswd)
            {
                Session::setFlash('error', "Le nouveau mot de passe doit être différent de l'ancien mot de passe.");
                $this->view('admin/edtpswd',  $data);
                return;
            }

             if($new_pswd !== $confirm_password)
            {
                Session::setFlash('error', "Les deux nouveaux mots de passe ne se correspondent pas.");
                $this->view('admin/edtpswd',  $data);
                return;
            }
            if(!password_verify($old_pswd, $admin->pswd))
            {
                Session::setFlash('error', "Ancien mot de passe incorrect.");
                $this->view('admin/edtpswd',  $data);
                return;
            }

            $hashedPassword = password_hash($new_pswd, PASSWORD_ARGON2I);

            $dataEdtPswdUs = [
                'pswd'      => $hashedPassword,
                'admin_id'  => $admin->admin_id,
            ];

            if($this->AdminModel->update($dataEdtPswdUs, 'admin_id'))
            {
                Session::setFlash('success', 'Mot de passe modifié avec succès.');
                Utils::redirect('dashboard');
            }
        }

        $this->view('admin/edtpswd', $data);
    }

    public function dashboard() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        $dbCategories = $this->CategoryModel->all();
        $BolokeleId = $dbCategories[0]->category_id;
        $MaatId = $dbCategories[1]->category_id;

        $query = isset($_GET['q']) ? trim($_GET['q']) : '';
        $search = ($query !== '') ? basename($query) : null;
        $sttGet = basename($_GET['stt'] ?? '');
        $psnPg = (int) basename($_GET['page'] ?? 1);

        $stt = "";
        
        if($sttGet === 'active' || !isset($_GET['stt']))
            $stt = ARRAY_STATUS_MEMBER[2];
        elseif($sttGet === 'att_engagement')
            $stt = ARRAY_STATUS_MEMBER[0];
        elseif($sttGet === 'att_validation')
            $stt = ARRAY_STATUS_MEMBER[1];
        elseif($sttGet === 'suspended')
            $stt = ARRAY_STATUS_MEMBER[3];
        elseif($sttGet === 'inactive')
            $stt = ARRAY_STATUS_MEMBER[5];

        $results = $this->MembreModel->findAllMembres($psnPg, $search, ['status' => $stt], 10);
        $allMembres = $results['data'];

        $NbrAllMembres = $this->MembreModel->countAll(['status' => ARRAY_STATUS_MEMBER[2]], $cacheKey);
        $NbrAllMembresAttente = $this->MembreModel->countAll(['status' => 'attente_engagement', 'status' => 'attente_integration'], $cacheKey);
        $totalPayment = $this->PaymentModel->getTotalPayments();
        $tauxEngagement = $this->MembreModel->calculerTauxEngagementApprouve();
        $nbrEnseignementMaat = count($this->EnseignementModel->all($MaatId));
        $nbrEnseignementBolokele = count($this->EnseignementModel->all($BolokeleId));
        $nbrEnseignement = $nbrEnseignementMaat + $nbrEnseignementBolokele;

        $data = [
            'allMembres' => $allMembres,
            'NbrAllMembres' => $NbrAllMembres,
            'NbrAllMembresAttente' => $NbrAllMembresAttente,
            'totalPayment' => $totalPayment,
            'tauxEngagement' => $tauxEngagement,
            'nbrEnseignement' => $nbrEnseignement,
        ];

        $this->view('admin/dashboard', $data);
    }

    public function comptabilite() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        $allPayment = $this->PaymentModel->getAllPayments();  
        $allDepense = $this->DepenseModel->getAllDepenses();
        $totalPayment = $this->PaymentModel->getTotalPayments();  
        $totalDepense = $this->DepenseModel->getTotalDepenses();
        $totalPaymentMonth = $this->PaymentModel->getTotalPaymentsMonth();
        $totalDepenseMonth = $this->DepenseModel->getTotalDepensesMonth();
        $totalPaymentYear = $this->PaymentModel->getTotalPaymentsYear();
        $totalDepenseYear = $this->DepenseModel->getTotalDepensesYear();

        $SoldeKpay = $this->PaymentModel->KpayGetSolde();
        $xaf = $SoldeKpay[0]['balance'];
        $cdf = $SoldeKpay[1]['balance'];
        // $xafExchange = $this->PaymentModel->KpayExchangeRate('XAF', 'CDF');
        // (int) $TotalSolde = $cdf + ($xaf * $xafExchange['rate']);
        // var_dump($TotalSolde); die;

        $data = [
            'allPayment' => $allPayment,
            'allDepense' => $allDepense,
            'totalPayment' => $totalPayment,
            'totalDepense' => $totalDepense,
            'totalPaymentMonth' => $totalPaymentMonth,
            'totalDepenseMonth' => $totalDepenseMonth,
            'totalPaymentYear' => $totalPaymentYear,
            'totalDepenseYear' => $totalDepenseYear,
            'SoldeKpay' => $SoldeKpay,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_ajouter_depense']))
        {
            $titre = Utils::sanitize(trim($_POST['titre'] ?? ''));
            $montant = Utils::sanitize(trim($_POST['montant'] ?? ''));
            $devise = Utils::sanitize(trim($_POST['devise'] ?? ''));
            $description = Utils::sanitize(trim($_POST['description'] ?? ''));

            if($titre === '' || $montant === '' || $devise === '' || $description === '')
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('admin/comptabilite',  $data);
                return;
            }

            if(!is_numeric($montant) || $montant <= 0)
            {
                Session::setFlash('error', 'Le montant doit être un nombre positif.');
                $this->view('admin/comptabilite',  $data);
                return;
            }

            $depenseData = [
                'depense_id' => Utils::generateUuidV4(),
                'titre' => $titre,
                'montant' => (float)$montant,
                'devise' => strtoupper($devise),
                'description' => $description,
                'date_depense' => date('Y-m-d H:i:s'),
            ];

            if($this->DepenseModel->insert($depenseData))
            {
                Session::setFlash('success', 'Dépense ajoutée avec succès.');
                Utils::redirect('comptabilite');
            } else {
                Session::setFlash('error', "Une erreur est survenue lors de l'ajout de la dépense.");
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_retrait']))
        {
            $numero = Utils::sanitize(trim($_POST['numero'] ?? ''));
            $montant = Utils::sanitize(trim($_POST['montant'] ?? ''));
            
            $externalId = uniqid('payment_', true);
            $DataResponse = $this->PaymentModel->KpayRetraitGateway($montant, $externalId, $numero);
            var_dump($DataResponse); die;
            Utils::redirect($DataResponse['gatewayUrl']);
            exit;
        }

        $this->view('admin/comptabilite', $data);
    }

    public function add() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_add'])) 
        {
            $email = Utils::sanitize(trim($_POST['email'] ?? ''));
            $nom = Utils::sanitize(trim($_POST['nom'] ?? ''));

            if($email === '' || $nom === '')
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
            }
            else {
                $existingAdmin = $this->AdminModel->loginAdmin($email, $cacheKey);
                if ($existingAdmin) 
                {
                    Session::setFlash('error', 'Un administrateur avec cet email existe déjà.');
                } 
                else {
                    $defaultPassword = Utils::generateRandomPassword(10);
                    $hashedPassword = password_hash($defaultPassword, PASSWORD_ARGON2I);

                    $adminData = [
                        'admin_id' => Utils::generateUuidV4(),
                        'nom' => $nom,
                        'email' => $email,
                        'pswd' => $hashedPassword,
                        'created_at' => date('Y-m-d H:i:s'),
                    ];
                    
                    $messageBody = "<p>Bonjour $nom,</p>
                    <p>Votre compte administrateur a été créé avec succès sur ". SITE_NAME .".</p>
                    <p>Voici vos informations de connexion :</p>
                    <ul style='margin-bottom: 15px;'>
                        <li><strong>Email :</strong> $email</li>
                        <li><strong>Mot de passe :</strong> $defaultPassword</li>
                    </ul>
                    <p style='text-align: center; margin-top: 20px; margin-bottom: 20px; '><a href='" . SITE_URL . "/admin/login' style='text-decoration: none; padding: 13px; border-radius: 5px; background-color: #cfbb30; color: #000f0e;'>Connexion</a></p>
                    <p style='margin-top: 15px;'>Nous vous recommandons de changer votre mot de passe après votre première connexion pour des raisons de sécurité.</p>
                    <p>Cordialement,<br>L'équipe de ". SITE_NAME ."</p>";

                    if ($this->AdminModel->insert($adminData)) 
                    {
                        if($this->sendEmailModel->sendEmail(
                            $email, 
                            'Création de votre compte administrateur - '. SITE_NAME,
                            $messageBody
                        )) {
                            Session::setFlash('success', "Administrateur ajouté avec succès. Mot de passe par défaut : $defaultPassword");
                            Utils::redirect('/admin/dashboard');
                        }
                        
                    } else {
                        Session::setFlash('error', "Une erreur est survenue lors de l'ajout de l'administrateur.");
                    }
                }
            }
        }

        $this->view('admin/add');
    }

    public function settings()
    {
        Auth::requireLogin('admin');
        $casheKey = 'admin_administraction';

        $this->view('admin/settings');
    }

    public function membres() 
    {
        Auth::requireLogin('admin');
        // var_dump(Session::get('admin')); die;
        $cacheKey = 'admin_administraction';
        
        $sttGet = basename($_GET['stt'] ?? '');

        $memberStatuses = [
            'active' => ['status' => ARRAY_STATUS_MEMBER[2], 'order' => 'nom_postnom', 'direction' => 'ASC'],
            'att_validation' => ['status' => ARRAY_STATUS_MEMBER[1], 'order' => 'created_at', 'direction' => 'ASC'],
            'inactive' => ['status' => ARRAY_STATUS_MEMBER[5], 'order' => 'updated_at', 'direction' => 'DESC'],
            'att_rejete' => ['status' => ARRAY_STATUS_MEMBER[4], 'order' => 'updated_at', 'direction' => 'DESC'],
            'suspended' => ['status' => ARRAY_STATUS_MEMBER[3], 'order' => 'updated_at', 'direction' => 'DESC'],
        ];
        $currentStatus = isset($memberStatuses[$sttGet]) ? $sttGet : 'active';
        $stt = $memberStatuses[$currentStatus]['status'];
        $allMembres = [];
        foreach ($memberStatuses as $key => $statusConfig) {
            $results = $this->MembreModel->findAllMembres(
                1,
                null,
                ['status' => $statusConfig['status']],
                null,
                $statusConfig['order'],
                $statusConfig['direction'],
                false
            );
            foreach ($results['data'] as $membre) {
                $membre->admin_filter_status = $key;
                $allMembres[] = $membre;
            }
        }
        $totalrecords = count($allMembres);

        $NbrAllMembres = $this->MembreModel->countAll(['status' => ARRAY_STATUS_MEMBER[2]], $cacheKey);
        $NbrAllMembresAttente = $this->MembreModel->countAll(['status' => ARRAY_STATUS_MEMBER[1]], $cacheKey);
        $NbrAllMembresInities = $this->MembreModel->countAll(['niveau_initiation' => [ARRAY_TYPE_NIVEAU_INITIATION[1],ARRAY_TYPE_NIVEAU_INITIATION[2]]], $cacheKey);
        $totalPaymentMonth = $this->PaymentModel->getTotalPaymentsMonth();

        $data = [
            'allMembres' => $allMembres,
            'totalrecords' => $totalrecords,
            'NbrAllMembres' => $NbrAllMembres,
            'NbrAllMembresAttente' => $NbrAllMembresAttente,
            'totalPaymentMonth' => $totalPaymentMonth,
            'NbrAllMembresInities' => $NbrAllMembresInities,
            'stt' => $stt,
            'currentStatus' => $currentStatus
        ];

        foreach($allMembres as $membre) {
            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_vwfl'.$membre->member_id]))
            {
                $pathFileEnc = htmlspecialchars_decode(Utils::sanitize($membre->document_path));
                $pathFilePdf = FILE_VIEW_FOLDER_PATH ."file.". $membre->document_ext;

                $res = $this->MembreModel->dechiffreePdf($pathFilePdf,$pathFileEnc, CLEF_CHIFFRAGE_FILE);

                if($res === true)
                {
                    Utils::redirect('membre/'.$membre->member_id.'?fl=file.'.$membre->document_ext);
                    unlink($pathFilePdf);
                }
            }
            
            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_delete'.$membre->member_id])) 
            {
                $mId = Utils::sanitize(trim($_POST['cllil_membre_id'.$membre->member_id] ?? ''));
                
                if($mId === $membre->member_id)
                {
                    if($this->MembreModel->delete($membre->member_id))
                    {
                        Session::setFlash('success', 'Membre supprimé avec succès.');
                        Utils::redirect('membres');
                    }    
                }
            }

            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_renvoyer_email'.$membre->member_id])) 
            {
                $mId = Utils::sanitize(trim($_POST['cllil_membre_id'.$membre->member_id] ?? ''));

                if($mId === $membre->member_id) {
                    try {
                        $lien_activation = $this->createMemberActivationLink($membre->member_id);
                    } catch (Throwable $exception) {
                        error_log('Member activation token creation failed: ' . $exception->getMessage());
                        Session::setFlash('error', "Impossible de créer un nouveau lien de définition du mot de passe.");
                        Utils::redirect('membres');
                        return;
                    }

                    ob_start();
                    include APP_PATH . 'templates/email/integration_active.php';
                    $messageBody = ob_get_clean();

                    if($this->sendEmailModel->sendEmail(
                        $membre->email,
                        'Intégration  - '. SITE_NAME,
                        $messageBody
                    )) {
                        Session::setFlash('success', "L'email de notification a été renvoyé avec succès.");
                        Utils::redirect('membres');
                        return;
                    }

                    Session::setFlash('error', "L'email n'a pas pu être envoyé.");
                    Utils::redirect('membres');
                    return;
                }
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_attente']))
        {
            $members = $this->MembreModel->allWhere("status", ARRAY_STATUS_MEMBER[1], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersAttenteIntegrationReport($members);
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_actifs']))
        {
            $members = $this->MembreModel->allWhere("status", ARRAY_STATUS_MEMBER[2], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersActifsReport($members);
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_suspendus']))
        {
            $members = $this->MembreModel->allWhere("status", ARRAY_STATUS_MEMBER[3], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersIntegrationRejeteReport($members);
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_rejetes']))
        {
            $members = $this->MembreModel->allWhere("status", ARRAY_STATUS_MEMBER[4], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersIntegrationRejeteReport($members);
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_inactifs']))
        {
            $members = $this->MembreModel->allWhere("status", ARRAY_STATUS_MEMBER[5], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersIntegrationValideReport($members);
        }

        $this->view('admin/membres', $data);
    }

    public function membres_a_supprimer()
    {
        Auth::requireLogin('admin');

        $members = $this->MembreModel->findWithoutStatus();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['supprimer_tous'])) {
                $deleted = 0;
                foreach ($members as $member) {
                    if ($this->MembreModel->delete($member->member_id)) {
                        $deleted++;
                    }
                }

                Session::setFlash(
                    'success',
                    $deleted . ' membre(s) sans statut supprimé(s) avec succès.'
                );
                Utils::redirect('/admin/membres_a_supprimer');
                return;
            }

            $memberId = trim($_POST['member_id'] ?? '');
            foreach ($members as $member) {
                if ((string) $member->member_id === $memberId) {
                    if ($this->MembreModel->delete($member->member_id)) {
                        Session::setFlash('success', 'Membre supprimé avec succès.');
                    }
                    Utils::redirect('/admin/membres_a_supprimer');
                    return;
                }
            }

            Session::setFlash('error', 'Le membre sélectionné n’est plus disponible.');
            Utils::redirect('/admin/membres_a_supprimer');
            return;
        }

        $this->view('admin/membres_a_supprimer', [
            'members' => $members,
            'title' => 'Admin - Membres à supprimer',
        ]);
    }

    public function engages() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';
        
        $sttGet = basename($_GET['stt'] ?? '');

        $engagementStatuses = [
            'approuve' => ['status' => ARRAY_STATUS_ENGAGEMENT[0], 'order' => 'M.nom_postnom'],
            'non_approuve' => ['status' => ARRAY_STATUS_ENGAGEMENT[1], 'order' => 'E.signed_at'],
            'rejete' => ['status' => ARRAY_STATUS_ENGAGEMENT[2], 'order' => 'E.signed_at'],
        ];
        $currentStatus = isset($engagementStatuses[$sttGet]) ? $sttGet : 'approuve';
        $stt = $engagementStatuses[$currentStatus]['status'];
        $AllEngages = [];
        foreach ($engagementStatuses as $key => $statusConfig) {
            $results = $this->MembreModel->findAllEngages(
                1,
                null,
                ['statut' => $statusConfig['status']],
                null,
                $statusConfig['order'],
                "ASC",
                false
            );
            foreach ($results['data'] as $membre) {
                $membre->admin_filter_status = $key;
                $AllEngages[] = $membre;
            }
        }
        $totalrecords = count($AllEngages);

        $NbrAllEngages = $this->EngagementModel->countAll(['statut' => ARRAY_STATUS_ENGAGEMENT[0]], $cacheKey);
        $NbrAllEngagesAttente = $this->EngagementModel->countAll(['statut' => ARRAY_STATUS_ENGAGEMENT[1]], $cacheKey);
        $totalPaymentMonth = $this->PaymentModel->getTotalPaymentsMonth();
        $membresEngages = $this->MembreModel->countEngagedMembers();
        $membresEngagesRejetes = $this->EngagementModel->countAll(['statut' => ARRAY_STATUS_ENGAGEMENT[2]], $cacheKey);

        $data = [
            'AllEngages' => $AllEngages,
            'totalrecords' => $totalrecords,
            'NbrAllEngages' => $NbrAllEngages,
            'NbrAllEngagesAttente' => $NbrAllEngagesAttente,
            'totalPaymentMonth' => $totalPaymentMonth,
            'membresEngages' => $membresEngages,
            'membresEngagesRejetes' => $membresEngagesRejetes,
            'currentStatus' => $currentStatus
        ];

        foreach($AllEngages as $membre) {
            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_vwfl'.$membre->member_id]))
            {
                $pathFileEnc = htmlspecialchars_decode(Utils::sanitize($membre->document_path));
                $pathFilePdf = FILE_VIEW_FOLDER_PATH ."file.". $membre->document_ext;

                $res = $this->MembreModel->dechiffreePdf($pathFilePdf,$pathFileEnc, CLEF_CHIFFRAGE_FILE);

                // if($res === true)
                // {
                    Utils::redirect('membre/'.$membre->member_id.'?fl=file.'.$membre->document_ext);
                    unlink($pathFilePdf);
                // }
            }
            
            // if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_delete'.$membre->member_id])) 
            // {
            //     $mId = Utils::sanitize(trim($_POST['cllil_membre_id'.$membre->member_id] ?? ''));
                
            //     if($mId === $membre->member_id)
            //     {
            //         if($this->MembreModel->delete($membre->member_id))
            //         {
            //             Session::setFlash('success', 'Membre supprimé avec succès.');
            //             Utils::redirect('membres');
            //         }    
            //     }
            // }
        }

        $this->view('admin/engages', $data);
    }

    public function inities() 
    {
        
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';
        
        $initiationTypes = [
            'neuvaine' => ARRAY_TYPE_NIVEAU_INITIATION[3],
            '30jours' => ARRAY_TYPE_NIVEAU_INITIATION[2],
            '15jours' => ARRAY_TYPE_NIVEAU_INITIATION[1],
            'novice' => ARRAY_TYPE_NIVEAU_INITIATION[0],
        ];
        $typeInitiationGet = basename($_GET['tpint'] ?? 'neuvaine');
        if (!isset($initiationTypes[$typeInitiationGet])) {
            $typeInitiationGet = 'neuvaine';
        }

        $order_where = "nom_postnom";
        $order_by = "ASC";

        $allMembres = [];
        foreach ($initiationTypes as $status => $niveauInitiation) {
            $results = $this->MembreModel->findAllMembres(1, null, ['niveau_initiation' => $niveauInitiation], null, $order_where, $order_by, false);
            $membersForStatus = $results['data'];

            foreach ($membersForStatus as $membre) {
                $membre->admin_filter_status = $status;
                $allMembres[] = $membre;
            }
        }

        $NbrAllMembresNeuvaine = $this->MembreModel->countAll(['niveau_initiation' => ARRAY_TYPE_NIVEAU_INITIATION[3]], $cacheKey);
        $NbrAllMembres30 = $this->MembreModel->countAll(['niveau_initiation' => ARRAY_TYPE_NIVEAU_INITIATION[2]], $cacheKey);
        $NbrAllMembres15 = $this->MembreModel->countAll(['niveau_initiation' => ARRAY_TYPE_NIVEAU_INITIATION[1]], $cacheKey);
        $NbrAllMembresNovice = $this->MembreModel->countAll(['niveau_initiation' => ARRAY_TYPE_NIVEAU_INITIATION[0]], $cacheKey);

        $data = [
            'allMembres' => $allMembres,
            'NbrAllMembresNeuvaine' => $NbrAllMembresNeuvaine,
            'NbrAllMembres30' => $NbrAllMembres30,
            'NbrAllMembresNovice' => $NbrAllMembresNovice,
            'NbrAllMembres15' => $NbrAllMembres15,
            'currentInitiationStatus' => $typeInitiationGet,
        ];

        foreach($allMembres as $membre) {
            if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_vwfl'.$membre->member_id]))
            {
                $pathFileEnc = htmlspecialchars_decode(Utils::sanitize($membre->document_path));
                $pathFilePdf = FILE_VIEW_FOLDER_PATH ."file.". $membre->document_ext;

                $res = $this->MembreModel->dechiffreePdf($pathFilePdf,$pathFileEnc, CLEF_CHIFFRAGE_FILE);

                if($res === true)
                {
                    Utils::redirect('membre/'.$membre->member_id.'?fl=file.'.$membre->document_ext);
                    unlink($pathFilePdf);
                }
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_novices']))
        {
            $members = $this->MembreModel->allWhere("niveau_initiation", ARRAY_TYPE_NIVEAU_INITIATION[0], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersInitiesReport($members, "liste des membres pas encore initiés");
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_15']))
        {
            $members = $this->MembreModel->allWhere("niveau_initiation", ARRAY_TYPE_NIVEAU_INITIATION[1], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersInitiesReport($members, "liste des membres initiés : 15 jours");
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_30']))
        {
            $members = $this->MembreModel->allWhere("niveau_initiation", ARRAY_TYPE_NIVEAU_INITIATION[2], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersInitiesReport($members, "liste des membres initiés : 30 jours");
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_neuvaine']))
        {
            $members = $this->MembreModel->allWhere("niveau_initiation", ARRAY_TYPE_NIVEAU_INITIATION[3], "nom_postnom", "ASC");
            $this->PdfModel->generateMembersInitiesReport($members, "liste des membres initiés : neuvaine");
        }

        $this->view('admin/inities', $data);
    }

    public function membre($membreId) 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';        
        $name = basename($_GET['fl'] ?? '');
        $pathFilePdf = FILE_VIEW_FOLDER_PATH . $name;

        if (!$name && !file_exists($pathFilePdf)) {
            // Utils::redirect(RETOUR_EN_ARRIERE);
            // exit;
        }

        $Membre = $this->MembreModel->findByMemberId($membreId);
        if(!$Membre) {
            Utils::redirect('../membres');
            return;
        }

        $MembreMotif = $this->ActionsRaisonsModel->find($membreId, ARRAY_ACTIONS_RAISONS[0]);
        $Payment = $this->PaymentModel->getPayment($membreId, $Membre->engagement_id);
        $Paiements = $this->PaymentModel->getPaymentsByMember($membreId);
        $invitedMembers = $this->MembreModel->allWhere('invited_by', $membreId, 'created_at', 'DESC');

        $data = [
            'membreId' => $membreId,
            'Membre' => $Membre,
            'MembreMotif' => $MembreMotif,
            'Payment' => $Payment,
            'Paiements' => $Paiements,
            'invitedMembers' => $invitedMembers,
            'name' => $name,
            'pathFilePdf' => $pathFilePdf,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_delete']))
        {
            if($this->MembreModel->delete($membreId))
            {
                Session::setFlash('success', 'Le membre a bien été supprimé du flux actif.');
                Utils::redirect('../membres');
                return;
            }

            Session::setFlash('error', 'Une erreur est survenue lors de la suppression du membre.');
            $this->view('admin/membre', $data);
            return;
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_integration_approuve'])) 
        {
            $passwordAlreadyDefined = !empty(trim((string) ($Membre->pswd ?? '')));

            if ($passwordAlreadyDefined) {
                if (!$this->MembreModel->update([
                    'member_id' => $membreId,
                    'status' => ARRAY_STATUS_MEMBER[2],
                ], 'member_id')) {
                    Session::setFlash('error', "Impossible d'activer le membre.");
                    $this->view('admin/membre', $data);
                    return;
                }

                $lien_activation = null;
                ob_start();
                include APP_PATH . 'templates/email/integration_active.php';
                $messageBody = ob_get_clean();

                if ($this->sendEmailModel->sendEmail(
                    $Membre->email,
                    'Intégration - ' . SITE_NAME,
                    $messageBody
                )) {
                    Session::setFlash('success', 'Membre approuvé et activé avec succès.');
                } else {
                    Session::setFlash('success', 'Membre approuvé et activé avec succès. Le courriel de confirmation n’a pas pu être envoyé.');
                }
                Utils::redirect('../membres');
                return;
            }

            try {
                $lien_activation = $this->createMemberActivationLink(
                    $membreId,
                    ARRAY_STATUS_MEMBER[5]
                );
            } catch (Throwable $exception) {
                error_log('Member approval token creation failed: ' . $exception->getMessage());
                Session::setFlash('error', "Impossible de créer le lien de définition du mot de passe.");
                $this->view('admin/membre', $data);
                return;
            }

            $passwordAlreadyDefined = false;
            ob_start();
            include APP_PATH . 'templates/email/integration_active.php';
            $messageBody = ob_get_clean();

            if ($this->sendEmailModel->sendEmail(
                $Membre->email,
                'Intégration - ' . SITE_NAME,
                $messageBody
            )) {
                Session::setFlash('success', 'Membre approuvé avec succès.');
                Utils::redirect('../membres');
                return;
            }

            Session::setFlash('error', "Le membre a été approuvé, mais l'email n'a pas pu être envoyé. Renvoyez-lui le lien depuis la liste des membres.");
            $this->view('admin/membre', $data);
            return;
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_renvoyer_email'])) 
        {
            if(isset($_POST['cllil_membre_renvoyer_email'])) 
            {
                $subject = 'Intégration  - '. SITE_NAME;
                $messageBody = '';

                if($Membre->status === ARRAY_STATUS_MEMBER[4])
                {
                    $motif = $MembreMotif->raison ?? 'Votre demande d\'intégration n\'a pas été retenue.';
                    $lien_correction = SITE_URL . '/membre/rjtdmdf/' . $membreId;
                    ob_start();
                    include APP_PATH . 'templates/email/integration_rejete.php';
                    $messageBody = ob_get_clean();
                    $subject = 'Rejet de votre intégration  - '. SITE_NAME;
                }
                else
                {
                    try {
                        $lien_activation = $this->createMemberActivationLink($membreId);
                    } catch (Throwable $exception) {
                        error_log('Member activation token creation failed: ' . $exception->getMessage());
                        Session::setFlash('error', "Impossible de créer un nouveau lien de définition du mot de passe.");
                        $this->view('admin/membre', $data);
                        return;
                    }

                    ob_start();
                    include APP_PATH . 'templates/email/integration_active.php';
                    $messageBody = ob_get_clean();
                }

                if($this->sendEmailModel->sendEmail(
                    $Membre->email, 
                    $subject, 
                    $messageBody
                )) 
                {
                    $successMessage = $Membre->status === ARRAY_STATUS_MEMBER[4]
                        ? "L'email de rejet a été renvoyé avec succès."
                        : "L'email de notification a été renvoyé avec succès.";
                    Session::setFlash('success', $successMessage);
                    Utils::redirect('../membres');
                    return;
                }

                Session::setFlash('error', "L'email n'a pas pu être envoyé.");
                $this->view('admin/membre', $data);
                return;
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_integration_rejeted'])) 
        {
            $motif = Utils::sanitize(trim($_POST['motif'] ?? ''));
            if(!$motif) {
                Session::setFlash('error', 'Veuillez fournir une raison pour le rejet du membre.');
                $this->view('admin/membre', $data);
                return;
            }
            $dataAddActionRaison = [
                'action_id' => Utils::generateUuidV4(),
                'member_id' => $membreId,
                'admin_id' => Session::get('admin')['admin_id'],
                'actions' => ARRAY_ACTIONS_RAISONS[0],
                'raison' => $motif,
                'created_at' => date('Y-m-d H:i:s')
            ];
            $updateDataMembre = [
                'member_id' => $membreId,
                'status' => ARRAY_STATUS_MEMBER[4]
            ];
            if($this->MembreModel->update($updateDataMembre, 'member_id') && $this->ActionsRaisonsModel->insert($dataAddActionRaison))
            {
                $lien_correction = SITE_URL . '/membre/rjtdmdf/' . $membreId;
                ob_start();
                include APP_PATH . 'templates/email/integration_rejete.php';
                $messageBody = ob_get_clean();

                if($this->sendEmailModel->sendEmail(
                    $Membre->email, 
                    'Rejet de votre intégration  - '. SITE_NAME, 
                    $messageBody
                )) 
                {
                    Session::setFlash('success', "Membre rejeté avec succès.");
                    Utils::redirect('../membres');
                }
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_eng_rejeted'])) 
        {
            $fileEngagement = STORAGE_UPLOAD . "engagement/" . $membreId . "/" . basename($Membre->document_path);
            if(file_exists($fileEngagement)) {
                unlink($fileEngagement);
            }
            $updateData = [
                'member_id' => $membreId,
                'statut' => ARRAY_STATUS_ENGAGEMENT[2]
            ];
            $updateDataMembre = [
                'member_id' => $membreId,
                'status' => ARRAY_STATUS_MEMBER[2]
            ];
            if($this->EngagementModel->update($updateData, 'member_id') && $this->MembreModel->update($updateDataMembre, 'member_id'))
            {
                Session::setFlash('success', "Engagement rejeté avec succès.");
                Utils::redirect('../engages');
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_approuve'])) 
        {
            if(isset($_POST['cllil_membre_approuve'])) {
                
                $statusM = ARRAY_STATUS_MEMBER[0];
                $updateData = [
                    'member_id' => $membreId,
                    'doc_approuved' => 1
                ];
                $updateDataMembre = [
                    'member_id' => $membreId,
                    'status' => $statusM
                ];
                if($this->EngagementModel->update($updateData, 'member_id') && $this->MembreModel->update($updateDataMembre, 'member_id'))
                {
                    Session::setFlash('success', 'Engagement approuvé avec succès.');
                    Utils::redirect('../engages');
                }
                
            } 
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_validate'])) 
        {
            if(isset($_POST['cllil_membre_validate']) && unlink($Membre->preuve_paiement)) 
            {
                $updateDataMembre = [
                    'member_id' => $membreId,
                    'bolokele' => 1,
                    'status' => ARRAY_STATUS_MEMBER[2]
                ];

                $updateDataEngagement = [
                    'member_id' => $membreId,
                    'preuve_paiement' => null,
                    'statut' => ARRAY_STATUS_ENGAGEMENT[0]
                ];

                $updateDataPayement = [
                    'pay_id' => $Payment->pay_id,
                    'payment_status' => ARRAY_PAYMENT_STATUS[1],
                    'verified_by_admin_id' => Session::get('admin')['admin_id'],
                ];
                if($this->MembreModel->update($updateDataMembre, 'member_id') 
                    && $this->PaymentModel->update($updateDataPayement, 'pay_id')
                    && $this->EngagementModel->update($updateDataEngagement, 'member_id'))
                {
                    Session::setFlash('success', 'Membre approuvé avec succès pour les enseignements avancés.');
                    Utils::redirect('../engages');
                }
                
            } 
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_download_engagement'.$membreId]))
        {
            $name_file = strtolower($Membre->nom_postnom .'_-_engagement.'. $Membre->document_ext);

            $res = Utils::dechiffreflpdf($this->EnseignementModel, $Membre->document_path, $name_file);
            $pathFilePdf = FILE_VIEW_FOLDER_PATH . $name_file;

            if($res === true && file_exists($pathFilePdf))
            {
                $this->EnseignementModel->download_file($pathFilePdf, $Membre->document_header_type);
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_delete'])) 
        {
            
            if($this->MembreModel->deleteAdmin($membreId))
            {
                Session::setFlash('success', 'Membre supprimé avec succès.');
                Utils::redirect('../membres');
            }
            
        }

        if($Membre->statut_engagement === ARRAY_STATUS_ENGAGEMENT[0] && $Payment)
        {
            if($Membre->status === ARRAY_STATUS_MEMBER[2])
            {
                if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_suspended']))   
                {
                    $updateDataMembre = [
                        'member_id' => $membreId,
                        'status' => ARRAY_STATUS_MEMBER[3]
                    ];
                    if($this->MembreModel->update($updateDataMembre, 'member_id'))
                    {
                        Session::setFlash('success', 'Membre suspendu avec succès.');
                        Utils::redirect('../membres');
                    }
                }
            }
            elseif($Membre->status === ARRAY_STATUS_MEMBER[3] || $Membre->status === ARRAY_STATUS_MEMBER[5])
            {
                if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_membre_active'])) 
                {
                    $updateDataMembre = [
                        'member_id' => $membreId,
                        'status' => ARRAY_STATUS_MEMBER[2]
                    ];
                    if($this->MembreModel->update($updateDataMembre, 'member_id'))
                    {
                        Session::setFlash('success', 'Membre réactivé avec succès.');
                        Utils::redirect('../membres');
                    }
                }
            }
        }

        
        $this->view('admin/membre', $data);
    }

    public function membres_suivi()
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        $search = isset($_GET['q']) ? trim($_GET['q']) : null;
        $sessionIdGet = isset($_GET['ssd']) ? basename($_GET['ssd']) : null;
        $allSessions = $this->SessionModel->all();
        $sessionSelect = $this->SessionModel->find($sessionIdGet);

        $membreSuivi = $this->MembreModel->getMembersActivityReport($search, $sessionIdGet);
        
        $data = [
            'title' => 'Liste des membres qui suivent les enseignements',
            'description' => 'Liste des membres qui suivent les enseignements',
            'membreSuivi' => $membreSuivi,
            'allSessions' => $allSessions,
            'sessionSelect' => $sessionSelect,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_expt_membres_suivi']))
        {
            $this->PdfModel->generateMembersActivityReport($membreSuivi, $sessionSelect);
        }
        
        $this->view('admin/membres_suivi', $data);
    }

    public function membre_suivi($memberId)
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        $membre = $this->MembreModel->findByMemberId($memberId);
        if(!$membre) {
            Utils::redirect('../membres_suivi');
            return;
        }
        $sessionIdGet = isset($_GET['ssd']) ? basename($_GET['ssd']) : null;
        $sessionSelect = $this->SessionModel->find($sessionIdGet);

        $suiviDetails = $this->MembreModel->getMemberDetailedReport($memberId, $sessionIdGet);
        $histoInitiation = $this->HistoriqueInitiationModel->find($memberId, $sessionIdGet);

        $data = [
            'title' => 'Détails du suivi du membre',
            'description' => 'Détails du suivi du membre',
            'membre' => $membre,
            'suiviDetails' => $suiviDetails,
            'histoInitiation' => $histoInitiation,
            'sessionSelect' => $sessionSelect,
        ];

        if(!$histoInitiation && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_membre_evoluer'])) 
        {
            $newNiveau = "";
            if($membre->niveau_initiation === ARRAY_TYPE_NIVEAU_INITIATION[0]) {
                $newNiveau = ARRAY_TYPE_NIVEAU_INITIATION[1];
            } elseif($membre->niveau_initiation === ARRAY_TYPE_NIVEAU_INITIATION[1]) {
                $newNiveau = ARRAY_TYPE_NIVEAU_INITIATION[2];
            } elseif($membre->niveau_initiation === ARRAY_TYPE_NIVEAU_INITIATION[2]) {
                $newNiveau = ARRAY_TYPE_NIVEAU_INITIATION[3];
            } else {
                Session::setFlash('error', 'Le membre a déjà atteint le niveau d\'initiation le plus élevé.');
                $this->view('admin/membre_suivi', $data);
                return;
            }

            if($newNiveau === '')
            {
                Session::setFlash('error', 'Une erreur est survenue lors de l\'évolution du membre. Veuillez réessayer.');
                $this->view('admin/membre_suivi', $data);
                return;
            }

            $updateData = [
                'member_id' => $memberId,
                'niveau_initiation' => $newNiveau
            ];

            $historyData = [
                'member_id'       => $memberId,
                'session_id'      => $sessionIdGet, // ID de la session provenant du $_GET['ssd']
                'ancien_niveau'       => $membre->niveau_initiation,
                'nouveau_niveau'       => $newNiveau,
                'pourcentage_lecture' => $suiviDetails['stats']['progress_bar'],
            ];

            if($this->HistoriqueInitiationModel->insert($historyData) && $this->MembreModel->update($updateData, 'member_id') )
            {
                Session::setFlash('success', 'Membre évolué avec succès au niveau d\'initiation : ' . $newNiveau);
                Utils::redirect('../membre_suivi/' . $memberId . '?ssd=' . $sessionIdGet);
            } else {
                Session::setFlash('error', 'Une erreur est survenue lors de l\'évolution du membre. Veuillez réessayer.');
                $this->view('admin/membre_suivi', $data);
                return;
            }
        }
        
        $this->view('admin/membre_suivi', $data);
    }

    public function addenseignant() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        $data = [];
        
        $dbEmails = $this->EnseignantModel->getEmails();
        foreach ($dbEmails as $dbEmail) 
        {
            $dbEmails[] = $dbEmail->email;
        }

        $dbPhoneNumbers = $this->EnseignantModel->getPhoneNumbers();
        foreach ($dbPhoneNumbers as $dbPhoneNumber) 
        {
            $dbPhoneNumbers[] = $dbPhoneNumber->phone_number;
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_add_enseignant'])) 
        {
            $nom_complet = Utils::sanitize(trim($_POST['nom_complet'] ?? ''));
            $email = Utils::sanitize(trim($_POST['email'] ?? ''));
            $phone_number = Utils::sanitize(trim($_POST['phone_number'] ?? ''));
            $biographie = Utils::sanitize(trim($_POST['biographie'] ?? ''));

            if(!$nom_complet || !$email || !$phone_number || !$biographie)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('admin/addenseignant');
                return;
            }
            if(in_array($email, $dbEmails))
            {
                Session::setFlash('error', 'Un enseignant avec cet email existe déjà.');
                $this->view('admin/addenseignant');
                return;
            }
            if(in_array($phone_number, $dbPhoneNumbers))
            {
                Session::setFlash('error', 'Un enseignant avec ce numéro de téléphone existe déjà.');
                $this->view('admin/addenseignant');
                return;
            }

            $enseignantId = Utils::generateUuidV4();
            $tokenid = Utils::generateUuidV4();
            $token = Utils::generateToken(60);
            $tokenStatus = ARRAY_STATUS_TOKEN[1]; // non utilisé
            $expiryDate = Utils::getExpiryDateToken();
            
            $dataAddToken = [
                'token_id'      => $tokenid,
                'token'         => $token,
                'status'        => $tokenStatus,
                'expired_at'    => $expiryDate,
                'user_id'       => $enseignantId,
            ];

            $dataAddEnseignant = [
                'enseignant_id' => $enseignantId,
                'nom_complet'   => $nom_complet,
                'email'         => $email,
                'phone_number'  => $phone_number,
                'biographie'    => $biographie,
                'token'         => $token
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
                    $this->view('admin/addenseignant', $data);
                    return;
                }
                // verif mime reel
                $mime = mime_content_type($file['tmp_name']);
                if (!in_array($mime, $allowedTypes))
                {
                    Session::setFlash('error', "Format du fichier non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('admin/addenseignant', $data);
                    return;
                }
                $pathDossier = $this->EnseignementModel->cheminDossierPdf($enseignantId, "enseignants");
                $nomFichier = str_replace(' ', '_', $nom_complet) .'.'. $ext;
                $fichierPath = $pathDossier ."/". $nomFichier;
                $uploadPath = BASE_PATH . $fichierPath;

                if(!is_dir($pathDossier)) {
                    if(!mkdir($pathDossier, 0777, true)) 
                    {
                        Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                        $this->view('admin/addenseignant',  $data);
                        return;
                    }
                }

                if (move_uploaded_file($file['tmp_name'], $uploadPath))
                {
                    if(file_exists($uploadPath) && filesize($uploadPath) > 0) 
                    {
                        $dataAddEnseignant['path_profile']  = $fichierPath;
                        $resultUpload = true;                   
                    }

                } else {
                    Session::setFlash('error', "Impossible d'enregistrer le document.");
                    $this->view('admin/addenseignant', ['data' => $data]);
                    return;
                }
            }

            if($resultUpload)
            {
                if($this->EnseignantModel->insert($dataAddEnseignant) && $this->TokensModel->insert($dataAddToken))
                {
                    // envoi de mail de notification
                    $lien = SITE_URL . '/auth/esgnt/' . $enseignantId . '?tk=' . $tokenid;
                    ob_start();
                    include APP_PATH . 'templates/email/add_enseignant.php';
                    $messageBody = ob_get_clean();

                    if($this->sendEmailModel->sendEmail(
                        $email, 
                        'Invitation de devenir enseignant - '. SITE_NAME, 
                        $messageBody
                    )) 
                    {
                        Session::setFlash('success', 'Un email d\'invitation a été envoyé à l\'enseignant.');
                        Utils::redirect('enseignants');
                    }
                } else {
                    Session::setFlash('error', "Une erreur est survenue lors de l'ajout de l'enseignant.");
                    $this->view('admin/addenseignant', $data);
                    return;
                }
            } else {
                Session::setFlash('error', "Veuillez ajouter une photo de profil pour l'enseignant.");
                $this->view('admin/addenseignant', $data);;
                return;
            }
        }

        $this->view('admin/addenseignant');
    }

    public function vwenseignant($enseignantId) 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';        

        $Enseignant = $this->EnseignantModel->findByEnseignantId($enseignantId);
        if(!$Enseignant) {
            Utils::redirect('../enseignants');
            return;
        }

        $data = [
            'Enseignant' => $Enseignant,
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_enseignant_enpause'])) 
        {
            if(isset($_POST['cllil_enseignant_enpause'])) 
            {
                $updateDataEnseignant = [
                    'enseignant_id' => $enseignantId,
                    'status' => ARRAY_STATUS_ENSEIGNANT[2]
                ];
                if($this->EnseignantModel->update($updateDataEnseignant, 'enseignant_id'))
                {
                    Session::setFlash('success', "Enseignant $Enseignant->nom_complet mis en pause avec succès.");
                    Utils::redirect('../enseignants');
                } 
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_enseignant_active'])) 
        {
            if(isset($_POST['cllil_enseignant_active'])) 
            {
                $updateDataEnseignant = [
                    'enseignant_id' => $enseignantId,
                    'status' => ARRAY_STATUS_ENSEIGNANT[0]
                ];
                if($this->EnseignantModel->update($updateDataEnseignant, 'enseignant_id'))
                {
                    Session::setFlash('success', "Enseignant $Enseignant->nom_complet réactiver avec succès.");
                    Utils::redirect('../enseignants');
                } 
            }
        }

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_enseignant_delete'])) 
        {
            if(isset($_POST['cllil_enseignant_delete'])) 
            {
                if($this->EnseignantModel->delete($enseignantId))
                {
                    Session::setFlash('success', "Enseignant $Enseignant->nom_complet supprimé avec succès.");
                    Utils::redirect('../enseignants');
                } 
            }
        }

        $this->view('admin/vwenseignant', $data);
    }

    public function enseignants() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        $allEnseignants = $this->EnseignantModel->all();
        
        $data = [
            'allEnseignants' => $allEnseignants,
        ];

        $this->view('admin/enseignants', $data);
    }

    public function enseignements() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';
        $BolokeleId = $this->dbCategories[0]->category_id;
        $MaatId = $this->dbCategories[1]->category_id;

        $search = isset($_GET['q']) ? trim($_GET['q']) : null;
        $sessionIdGet = isset($_GET['ssd']) ? basename($_GET['ssd']) : null;
        $categoryGet = isset($_GET['ct']) ? basename($_GET['ct']) : null;
        $allSessions = $this->SessionModel->all();
        $sessionSelect = $this->SessionModel->find($sessionIdGet);

        $allEnseignements = null;

        if($sessionIdGet) {
            $allEnseignements = $this->SerieModel->all($categoryGet, $sessionIdGet);
        }
        
        $data = [
            'allEnseignements' => $allEnseignements,
            'allSessions' => $allSessions,
            'sessionSelect' => $sessionSelect,
            'dbCategories' => $this->dbCategories,
            'sessionIdGet' => $sessionIdGet,
            'categoryGet' => $categoryGet,
        ];

        $this->view('admin/enseignements', $data);
    }

    public function livres() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';
        
        $Livres = $this->LivreModel->getAll();
        // var_dump($Livres);die;
        
        $data = [
            'Livres' => $Livres,
        ];

        $this->view('admin/livres', $data);
    }
    
    public function addlivre() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';
        
        $data = [
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_add_livre'])) 
        {
            $titre = Utils::sanitize(trim($_POST['titre'] ?? ''));
            $auteur = Utils::sanitize(trim($_POST['auteur'] ?? ''));
            $categorie = Utils::sanitize(trim($_POST['categorie'] ?? ''));
            $description = Utils::sanitize(trim($_POST['description'] ?? ''));
            
            if(!$titre || !$auteur || !$categorie || !$description)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('admin/addlivre',  $data);
                return;
            }

            $dataAddLivre = [
                'titre' => $titre,
                'auteur' => $auteur,
                'categorie' => $categorie,
                'description' => $description,
            ];

            if (!empty($_FILES['book_file']['name']) && !empty($_FILES['cover_file']['name']))
            {
                $file = $_FILES['book_file'];
                $file2 = $_FILES['cover_file'];
                $filename = $file['name'];
                $filename2 = $file2['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                $ext2 = strtolower(pathinfo($filename2, PATHINFO_EXTENSION));
                $allowedTypes = ['application/pdf', 'application/epub'];
                $allowedTypes2 = ['image/jpeg', 'image/png', 'image/jpg'];
                // Verif erreur d'upload
                if ($file['error'] !== UPLOAD_ERR_OK)
                {
                    Session::setFlash('error', "Erreur lors de l'envoi du document");
                    $this->view('admin/addlivre', $data);
                    return;
                }
                if ($file2['error'] !== UPLOAD_ERR_OK)
                {
                    Session::setFlash('error', "Erreur lors de l'envoi du couverture du livre");
                    $this->view('admin/addlivre', $data);
                    return;
                }
                // verif mime reel
                $mime = mime_content_type($file['tmp_name']);
                $mime2 = mime_content_type($file2['tmp_name']);
                if (!in_array($mime, $allowedTypes))
                {
                    Session::setFlash('error', "Format du fichier document non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('admin/addlivre', $data);
                    return;
                }
                if (!in_array($mime2, $allowedTypes2))
                {
                    Session::setFlash('error', "Format du fichier de l'image non autorisé ou mauvais format du fichier autorisé.");
                    $this->view('admin/addlivre', $data);
                    return;
                }

                $livreId = Utils::generateUuidV4();
                $pathDossier = $this->EnseignementModel->cheminDossierPdf($livreId, "livres");
                $nomFichier = str_replace([' ',"'","?"], '_', $titre) .'.'. $ext;
                $nomFichier2 = str_replace([' ',"'","?"], '_', $titre) .'.'. $ext2;
                $fichierPath = $pathDossier ."/". $nomFichier;
                $fichierPath2 = $pathDossier ."/". $nomFichier2;
                $uploadPath = BASE_PATH . $fichierPath;
                $uploadPath2 = BASE_PATH . $fichierPath2;

                if(!is_dir($pathDossier)) {
                    if(!mkdir($pathDossier, 0777, true)) 
                    {
                        Session::setFlash('error', "Une erreur est survenue. veuillez réessayez plutard.");
                        $this->view('admin/addlivre',  $data);
                        return;
                    }
                }

                if (move_uploaded_file($file['tmp_name'], $uploadPath) && move_uploaded_file($file2['tmp_name'], $uploadPath2))
                {
                    if(file_exists($uploadPath) && filesize($uploadPath) > 0 && file_exists($uploadPath2) && filesize($uploadPath2) > 0)
                    {
                        $dataAddLivre['livre_id']   = $livreId;
                        $dataAddLivre['url_livre']       = $fichierPath;
                        $dataAddLivre['url_couverture']       = $fichierPath2;
                        $resultUpload = true;                   
                    }

                } else {
                    Session::setFlash('error', "Impossible d'enregistrer le document.");
                    $this->view('admin/addlivre', ['data' => $data]);
                    return;
                }
            }
            
            if($resultUpload || !empty($_FILES['book_file']['name']) && !empty($_FILES['cover_file']['name']))
            {
                if($this->LivreModel->insert($dataAddLivre))
                {
                    Session::setFlash('success', 'Livre ajouté avec succès.');
                    Utils::redirect('livres');
                } else {
                    Session::setFlash('error', "Une erreur est survenue lors de l'ajout du livre.");
                    $this->view('admin/addlivre',  $data);
                    return;
                }
            }
        }

        $this->view('admin/addlivre', $data);
    }

    public function sessions() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        $dbCategories = $this->CategoryModel->all();
        $BolokeleId = $dbCategories[0]->category_id;
        $MaatId = $dbCategories[1]->category_id;

        $allSeries = $this->SerieModel->getAll();
        $allSessions = $this->SessionModel->all();
        
        $data = [
            'allSessions' => $allSessions,
        ];
        
        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_add_session'])) 
        {
            $nom = Utils::sanitize(trim($_POST['nom'] ?? ''));
            $date_debut = Utils::sanitize(trim($_POST['date_debut'] ?? ''));
            $date_fin = Utils::sanitize(trim($_POST['date_fin'] ?? ''));
            
            if(!$nom || !$date_debut || !$date_fin)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('admin/sessions',  $data);
                return;
            }
            if($date_debut < date('Y-m-d')) 
            {
                Session::setFlash('error', "La date de début n'est pas valide.");
                $this->view('admin/sessions',  $data);
                return;
            }
            $dateTime = strtotime($date_debut);
            $dureeSession = date('Y-m-d', strtotime("+ 20 days", $dateTime));
            if($date_fin <= $date_debut) 
            {
                Session::setFlash('error', "La date de fin n'est pas valide.");
                $this->view('admin/sessions',  $data);
                return;
            }
            if($date_fin < $dureeSession) 
            {
                Session::setFlash('error', "La " .$nom ."e session doit prendre fin au moins le ". date('d/m/Y', strtotime($dureeSession)));
                $this->view('admin/sessions',  $data);
                return;
            }

            $sessionId = Utils::generateUuidV4();

            $dataAddSession = [
                'session_id' => $sessionId,
                'nom' => $nom,
                'date_debut' => $date_debut,
                'date_fin' => $date_fin,
            ];

            $seriesIds = [];
            foreach ($allSeries as $serie) {
                $seriesIds[] = $serie->serie_id;
            }

            $teachingIds = $this->EnseignementModel->allIds();

            if($this->SessionModel->createWithAssociations($dataAddSession, $seriesIds, $teachingIds))
            {
                Session::setFlash('success', 'Session ajoutée avec succès.');
                Utils::redirect('sessions');
            } else {
                Session::setFlash('error', "Une erreur est survenue lors de l'ajout de la session.");
                $this->view('admin/sessions',  $data);
                return;
            }
        }

        $this->view('admin/sessions', $data);
    }

    public function admins() 
    {
        Auth::requireLogin('admin');
        $cacheKey = 'admin_administraction';

        $allAdmins = $this->AdminModel->all();
        
        $data = [
            'allAdmins' => $allAdmins,
        ];

        $this->view('admin/admins', $data);
    }

    public function login() 
    {
        Session::start();
        $cacheKey = 'admin_connexion';
        if (Session::isLogged('admin')) Utils::redirect('../admin/');

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_login'])) $this->auth($_POST, $cacheKey);
        $this->view('admin/login');
    }

    public function logout() {
        Session::destroy();
        Utils::redirect('../admin/login');
    }

    public function auth($Post, $cacheKey) 
    {
        $connect = Utils::sanitize(trim($Post['connect'] ?? ''));
        $password = Utils::sanitize(trim($Post['pswd'] ?? ''));

        $data = [
            'connect'   => $connect,
            'pswd'      => $password
        ];

        if($connect === '' || $password === '')
        {
            Session::setFlash('error', 'Remplissez correctement le formulaire.');
            $this->view('admin/login', ['data' => $data]);
            return;
        }

        $admin = $this->AdminModel->loginAdmin($connect, $cacheKey);
        if(!$admin) {
            Session::setFlash('error', 'Adresse mail ou nom incorrect.');
            $this->view('admin/login', ['data' => $data]);
            return;
        }

        if (password_verify($password, $admin->pswd)) {
            Session::set('admin', $admin);
            Session::setFlash('success', 'Connecté.');

            $returnUrl = $_SESSION['redirect_after_login'] ?? '../admin/dashboard';
            unset($_SESSION['redirect_after_login']);
            Utils::redirect($returnUrl);
        } else {
            Session::setFlash('error', 'Mot de passe incorrect.');
            $this->view('admin/login', ['data' => $data]);
            return;
        }
    }

    public function forgot_pswd() 
    {
        $data = [
            'title' => 'Mot de passe oublié',
            'description' => 'Mot de passe oublié',
        ];

        if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cllil_admin_forgot_pswd']))
        {
            $email = Utils::sanitize(trim($_POST['email'] ?? ''));

            if(!$email)
            {
                Session::setFlash('error', 'Remplissez correctement le formulaire.');
                $this->view('admin/forgot_pswd',  $data);
                return;
            }

            $Admin = $this->AdminModel->findByWhere('email', $email);
            if(!$Admin)
            {
                Session::setFlash('error', 'L\'adresse email n\'est pas correcte.');
                $this->view('admin/forgot_pswd',  $data);
                return;
            }

            $tokenDb = $this->TokensModel->findById($Admin->admin_id);
            if($tokenDb) $this->TokensModel->delete($Admin->admin_id, $tokenDb->token_id);
            
            $tokenid = Utils::generateUuidV4();
            $token = Utils::generateToken(60);
            $tokenStatus = ARRAY_STATUS_TOKEN[1]; // non utilisé
            $expiryDate = Utils::getExpiryDateToken();

            $dataAddToken = [
                'token_id'      => $tokenid,
                'token'         => $token,
                'status'        => $tokenStatus,
                'expired_at'    => $expiryDate,
                'user_id'       => $Admin->admin_id,
                'user_type'     => "admin",
            ];

            $dataUpdateUser = [
                'token'         => $token,
                'admin_id'       => $Admin->admin_id,
            ];

            if($this->TokensModel->insert($dataAddToken) && $this->AdminModel->update($dataUpdateUser))
            {
                // Envoi de l'email
                $lien_reset = SITE_URL . '/auth/uatvtdm/' . $Admin->admin_id . '?tk=' . $tokenid;
                ob_start();
                include APP_PATH . 'templates/email/forgot_pswd.php';
                $messageBody = ob_get_clean();

                if($this->sendEmailModel->sendEmail(
                    $Admin->email, 
                    'Réinitialisation de votre mot de passe - '. SITE_NAME, 
                    $messageBody
                )) 
                {
                    Session::setFlash('success', 'Un email de réinitialisation a été envoyé à votre adresse email.');
                    Utils::redirect('login');
                }
            }
            else {
                Session::setFlash('error', "Une erreur est survenue. Veuillez réessayez plutard.");
                $this->view('admin/forgot_pswd',  $data);
                return;
            }
        
        }

        $this->view('admin/forgot_pswd', $data);
    }
}
