<?php
    require_once __DIR__ . '../../utils/const.php';
    require_once UTILS_DIRECTORY . 'utils.php';
    require_once UTILS_DIRECTORY . 'erros.php';
    require_once UTILS_DIRECTORY . 'sucesso.php';

    /**
     * @author Pedro Stein Serer
     * (09/02/2026)
     * 
     * @version 1.0.1
     * @copyright DapioTec
     *
     * Arquivo que define os métodos para as requisições PHP.
     */


    class WorkerRequisicao
    {
        private string $contrato;
        private string $callback;
        private string $operacao;

        private string $tipoRequisicaoSelecionado;
        private array $tipoRequisicao = [
            'url-params'            => 0,
            'x-www-form-urlencoded' => 1,
            'multipart/form-data'   => 2,
            'json'                  => 3
        ];

        private string $metodoSelecionado;
        private string $nomeMetodoHttp;
        private array $metodosRequisicao = [
            'GET'    => 0,
            'POST'   => 1,
            'PUT'    => 2,
            'DELETE' => 3,
        ];

        private array $todasConstantes;
        private array $constantesSistema;

        private object $contratoSelecionado;

        // Inicia a classe atribuindo as funcionalidades do worker
        public function __construct(
            string $contratoRequisicao,
            string $callback,
            string $operacao,
            string $metodoRequisicao = 'GET',
            string $tipoRequisicao = 'url-params')
        {
            $metodoRequisicao = strtoupper($metodoRequisicao);

            // Verifica se o tipo e método de requisição são permitidos.
            if (!isset($this->tipoRequisicao[$tipoRequisicao])) {

                http_response_code(500);
                exit(json_encode((new Erros(FORMATO_REQUISICAO_INVALIDO))
                    ->obtemTipoErro('', 'ALERTA DE SEGURANÇA')));

            } else if (!isset($this->metodosRequisicao[$metodoRequisicao])) {

                http_response_code(500);
                exit(json_encode((new Erros(METODO_HTTP_NAO_ACEITO))
                    ->obtemTipoErro('', 'ALERTA DE SEGURANÇA')));

            } else {
                $this->contrato                  = $contratoRequisicao;
                $this->callback                  = $callback;
                $this->operacao                  = strtoupper($operacao);
                $this->tipoRequisicaoSelecionado = $this->tipoRequisicao[$tipoRequisicao];
                $this->metodoSelecionado         = $this->metodosRequisicao[$metodoRequisicao];
                $this->nomeMetodoHttp            = $metodoRequisicao;
            }
          
            // Carrega o arquivo de contrato e instancia a classe.
            $arquivoContrato = (CONTRACTS_DIRECTORY . 'contracts-' . $this->contrato . '.php');

            if (file_exists($arquivoContrato)) {
                require_once $arquivoContrato;
                
                $classe   = 'Contracts' . ucfirst($this->contrato) . 's';
                $this->contratoSelecionado = new $classe();

                $this->todasConstantes = get_defined_constants(true)['user'];
                $this->constantesSistema = $this->importaConstantesRequisicao($this->contrato);
            } else {
                http_response_code(404);
                exit(json_encode((new Erros(CONTRATO_NAO_EXISTE))->obtemTipoErro()));
            }
        }

        /**
         * Função que gerencia todo o processo de requisição e resposta do servidor.
         *
         * @return array Resposta do servidor.
         */

        public function processarRequisicao(): array
        {
            // ETAPA 1: Prepara a forma de recebimento dos dados.
            $this->selecionaTipoRequisicao();
            
            // ETAPA 2: Trata a entrada para evitar inconsistências.
            $this->trataEntrada();

            // ETAPA 3: Devolve a resposta para o cliente.
            $resposta = $this->processaResposta();

            return $resposta;
        }

        /**
         * Seleciona e normaliza os dados de entrada da requisição.
         *
         * Essa função lê o tipo da requisição previamente definido
         * em '$tipoRequisicaoSelecionado'.
         * 
         * Encerra a execução caso o formato seja inválido ou não suportado.
         *
         * @return void
         */

        private function selecionaTipoRequisicao(): void
        {
            $this->dadosEntrada = match ((int) $this->tipoRequisicaoSelecionado) {
                0       => $_GET,                 // URL PARAMS.
                1, 2    => $_POST,                // x-www-form-urlencoded, multipart/form-data.
                3       => $this->getJsonInput(), // JSON.
                default => exit(json_encode((new Erros(FORMATO_REQUISICAO_INVALIDO))
                                ->obtemTipoErro('', 'ALERTA DE SEGURANÇA')))
            };
        }

        /**
         * Resolve a lista de parâmetros permitidos, valida a entrada
         * e aplica sanitização nos dados recebidos.
         *
         * @return void
         */

        private function trataEntrada(): void
        {
            $nomeConstante = strtoupper($this->contrato) . "_PERMITIDOS_HTTP_" . $this->nomeMetodoHttp;
        
            if (!defined($nomeConstante)) {
                http_response_code(500);
                exit(json_encode((new Erros(METODO_HTTP_NAO_ACEITO))->obtemTipoErro()));
            }
            
            $arrayMetodo = constant($nomeConstante);
            $permitidosContrato = constant($nomeConstante);
            $quantidadePermitida = 0;
            
            // Valida a quantidade de parâmetros recebidos.
            if (isset($_GET['buscaEspecifico']) || isset($_GET['login'])) {
                $quantidadePermitida = 3;
            } elseif (isset($_GET['intervalo'])) {
                $quantidadePermitida = 4;
            } else {
                $quantidadePermitida = count($arrayMetodo);
            }
        
             // Validação de presença de dados.
            if (count($this->dadosEntrada) < $quantidadePermitida) {
                http_response_code(404);
                exit(json_encode((new Erros(DADOS_AUSENTES))
                    ->obtemTipoErro('FOI ENVIADO MENOS DADOS QUE O ESPERADO')));
            }
        
            $dadosTratados = [];
        
            foreach ($this->dadosEntrada as $chave => $dado) {
                // Se não está no contrato e não é chave de sistema, é lixo ou ataque.
                if (!in_array($chave, $permitidosContrato) && !in_array($chave, CHAVES_SISTEMA)) {
                    http_response_code(404);
                    exit(json_encode((new Erros(DADOS_AUSENTES))
                        ->obtemTipoErro("CAMPO: $chave, VALOR: $dado")));
                }
        
                // Se o dado for vazio gera erro de dados ausentes.
                if ($dado === '' && $dado !== '0' && $dado !== 0) {
                    http_response_code(404);
                    exit(json_encode((new Erros(DADOS_AUSENTES))
                        ->obtemTipoErro("O CAMPO '$chave' NÃO PODE SER VAZIO")));
                }
        
                // Limpa e armazena.
                $dadosTratados[$chave] = limpaDadosEntrada($dado);
            }
        
            $this->dadosEntrada = $dadosTratados;
        }

        /**
         * Executa o método do contrato e resolve a mensagem de retorno 
         * cruzando o sucesso/falha com as constantes pré-definidas.
         * 
         * @return array Resposta formatada.
         */

        private function processaResposta(): array
        {
            $metodo = $this->callback;
        
            // 1. Validação da existência do contrato.
            if (!method_exists($this->contratoSelecionado, $metodo)) {
                return (new Erros(METODO_CONTRATO_NAO_EXISTE))->obtemTipoErro();
            }
        
            // 2. Execução da função.
            $retorno = $this->contratoSelecionado->$metodo(...$this->dadosEntrada);
        
            // 3. Mapeamento de Status.
            $status   = (is_array($retorno) || $retorno === true) ? 'SUCESSO' : 'ERRO';
            $entidade = strtoupper($this->contrato);
            
            $acao = $this->operacao; 
        
            $nomeConstante = "{$status}_{$acao}_{$entidade}";
            $mensagem = defined($nomeConstante) ? constant($nomeConstante) : "Operação realizada com sucesso.";
        
            $this->definirStatusHttp($status, $mensagem);
        
            // 4. Retorno Unificado.
            if ($status === 'ERRO') {
                // Se o contrato retornou uma string, usa como log, senão usa a constante.
                $detalheParaLog = is_string($retorno) ? $retorno : $mensagem;
                return (new Erros($mensagem))->obtemTipoErro($detalheParaLog);
            }
        
            return [
                'sucesso'  => true,
                'mensagem' => $mensagem,
                'dados'    => (is_array($retorno)) ? $retorno : []
            ];
        }

        /**
         * Define o código de status HTTP e o Header com base no resultado da operação.
         * 
         * @param string $status 'SUCESSO' ou 'ERRO'
         * @param string $mensagem A mensagem de retorno para análise do tipo de erro.
         */
        
        private function definirStatusHttp(string $status, string $mensagem): void
        {
            if ($status === 'SUCESSO') {
                $codigo = ($this->metodoSelecionado == 1) ? 201 : 200;
            } else {
                // Verifica se o recurso foi ou não encontrado.
                if (
                    str_contains($mensagem, 'não está cadastrado') 
                        || str_contains($mensagem, 'não existe')
                        || str_contains($mensagem, 'não pode ser encontrado')
                        || str_contains($mensagem, 'inválidos')
                        || str_contains($mensagem, 'inválido')
                ) {
                    $codigo = 404;
                } elseif (str_contains($mensagem, 'ausentes')) {
                    $codigo = 400; // Bad Request.
                } else {
                    $codigo = 500; // Internal Server Error para erros reais de PDO.
                }
            }

            http_response_code($codigo);
        }

        /**
         * Filtra e retorna as constantes que são parte do contrato informado.
         *
         * @param string $tipoConstantes Recebe o nome do contrato.
         * 
         * @return array um vetor com todas as contanstes do contrato.
         */

        private function importaConstantesRequisicao(string $tipoConstantes): array
        {
            $constantes = [];

            foreach ($this->todasConstantes as $nome => $valor) {
                if (str_contains($nome, strtoupper($tipoConstantes))) {
                    $constantes[$nome] = $valor;
                }
            }

            return $constantes;
        }

        /**
         * Obtém e valida os dados JSON enviados na requisição.
         *
         * @return array JSON ou vetor nulo em caso de dados vazios.
         */

        private function getJsonInput(): array 
        {
            $json = json_decode(file_get_contents('php://input'), true);
            if (json_last_error() !== JSON_ERROR_NONE) exit(json_encode(JSON_INVALIDO));

            return $json ?? [];
        }
    }
