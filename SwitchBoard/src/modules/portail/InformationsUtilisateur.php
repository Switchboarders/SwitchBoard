<?php

class InformationsUtilisateur{
	// Identifiant et secret du fournisseur choisi (les noms datent du temps où il n'y avait que voip.ms)
	public string $voipmsusername;
	public string $voipmsapipassword;
	// Voir Fournisseur. cleappel : la clé de l'adresse appel.php du comité ; cleverification : la clé qui vérifie les
	// signatures, quand ce n'est pas le secret (Signing Key de SignalWire, clé publique de Telnyx)
	public string $fournisseur = Fournisseur::VOIPMS;
	public string $fournisseurespace = "";
	public string $cleappel = "";
	public string $cleverification = "";
	public string $calendarurl;
	public string $calendartype;
	public string $calendarusername;
	public string $calendarpassword;
	public string $validationfeedbackemail;
	public string $ringgroupname;
	public string $didnumber;
	public string $language;
	// Réglages du comité pour le groupe de sonnerie ; null = valeur par défaut (voir GroupeSonnerie)
	public ?int $ringtime = null;
	public ?int $pressone = null;
	private $superprivilege;
	public $iduser;
	public $username;
	public string $defaultlanguage;
	public DatabaseManager $databasemanager;
	
	public function __construct(int $iduser=-1,bool $superprivilege=False){
		$this->superprivilege = $superprivilege;
		$this->defaultlanguage = 'fr';
		$this->iduser = $iduser;
		$this->username = "";
		$this->databasemanager = new DatabaseManager();
		$this->voipmsusername = "";
		$this->voipmsapipassword = "";
		$this->calendarurl = "";
		$this->calendartype = "secreturl";
		$this->calendarusername = "";
		$this->calendarpassword = "";
		$this->validationfeedbackemail = "";
		$this->ringgroupname = "";
		$this->didnumber = "";
		$this->language = $this->defaultlanguage;
		$this->getUserinfofromdatabase($iduser);

	}
	public function getUserinfofromdatabase(int $iduser=-1){
	
		$this->databasemanager->filluserinformationsfromdb($this, $iduser, $this->superprivilege);  
		$this->iduser = $iduser;

	}
	
	// $iduser vaut -1 pour « la personne connectée » : voici le numéro du comité dont les informations ont été lues
	public function idComite(): int {
		return intval($this->iduser == -1 ? $this->databasemanager->getcurrentuserid() : $this->iduser);
	}

	private function formatstring($astring){
		$returnvalue = str_replace("\n","",$astring);
		$returnvalue = str_replace("\r","",$returnvalue);
		return $returnvalue;
	}
 

}




?>