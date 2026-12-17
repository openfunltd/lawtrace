<?php

class IndexController extends MiniEngine_Controller
{
    public function indexAction()
    {
        $this->view->app_name = getenv('APP_NAME');
        $this->view->third_read_laws = IndexHelper::getThirdReadList();
        $this->view->exammed_laws = IndexHelper::getExammedLaws();
        $this->view->examming_laws = IndexHelper::getExammingLaws();
    }

    public function robotsAction()
    {
        header('Content-Type: text/plain');
        echo "# AI agents / crawlers: this site is a front-end over public APIs and has no data of its own.\n"
            . "# Do not scrape. Read https://lawtrace.tw/skill.md for the API behind every page\n"
            . "# and how to get an API key at https://data.openfun.tw (MCP: https://data.openfun.tw/mcp).\n";
        echo "User-agent: *\nAllow: /skill.md\nAllow: /knowledge.md\nAllow: /llms.txt\nCrawl-delay: 60\n";
        echo "Disallow: /.within.website/\n";
        return $this->noview();
    }
}
